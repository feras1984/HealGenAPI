<?php

namespace App\Services\NotificationService;

use App\Events\Test\TestConfirmedByExpertEvent;
use App\Events\Test\TestFileUploadedEvent;
use App\Events\Test\TestForwardedByInspectorEvent;
use App\Events\Test\TestHisDispatchFailedEvent;
use App\Events\Test\TestImportedEvent;
use App\Events\Test\TestRejectedByExpertEvent;
use App\Events\Test\TestRetestRequestedEvent;
use App\Models\AppNotification;
use App\Models\PatientHeader;
use App\Models\User;
use App\Notifications\GenericHealGenNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class NotificationDispatcher
{
    /**
     * In-memory cache of dispatched notification UUIDs within the current lifecycle.
     *
     * @var array<string, bool>
     */
    protected array $dispatchedInLifecycle = [];

    public function __construct(
        protected RecipientResolver $recipientResolver
    ) {
    }

    /**
     * Dispatch notification(s) for TestImportedEvent ('Imported' or 'Blocked').
     */
    public function dispatchTestImported(TestImportedEvent $event): int
    {
        if (!$this->isStorageReady()) {
            return 0;
        }

        $patientHeader = $event->patientHeader;
        $patientHeader->loadMissing('device.location');

        $recipients = $this->recipientResolver->resolveForTestImported($patientHeader);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $isBlocked = $patientHeader->Status === 'Blocked';
        $type = $isBlocked ? 'test.blocked' : 'test.imported';
        $priority = $isBlocked ? 'high' : 'normal';
        $icon = $isBlocked ? 'shield-alert' : 'flask';

        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device?->device_code ?? 'Unknown Device';
        $locationName = $patientHeader->device?->location?->name ?? '';
        $locationSuffix = $locationName !== '' ? " at {$locationName}" : '';

        $title = $isBlocked
            ? 'Test Blocked from Inactive Device'
            : 'New Test Ready for Review';

        $message = $isBlocked
            ? "Test #{$patientHeader->Id} from inactive device {$deviceCode}{$locationSuffix} was blocked on import."
            : "Test #{$patientHeader->Id} from device {$deviceCode}{$locationSuffix} is ready for review.";

        $dispatched = 0;
        foreach ($recipients as $recipient) {
            $seed = "{$type}:{$recipient->id}:{$patientHeader->Id}";
            $uuid = self::generateDeterministicUuid($seed);

            $payload = new NotificationPayload(
                type: $type,
                category: 'tests',
                title: $title,
                message: $message,
                priority: $priority,
                action: [
                    'type' => 'navigate',
                    'route' => 'notifications.review',
                    'parameters' => ['notification' => $uuid],
                ],
                data: $this->buildTestMetadata($patientHeader, [
                    'title_key' => $isBlocked
                        ? 'notifications.events.test_blocked.title'
                        : 'notifications.events.test_imported.title',
                    'message_key' => $isBlocked
                        ? 'notifications.events.test_blocked.message'
                        : 'notifications.events.test_imported.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'location' => (string) $locationName,
                    ],
                    'idempotency_key' => $seed,
                ]),
                icon: $icon
            );

            if ($this->deliver($recipient, $payload, $uuid)) {
                $dispatched++;
            }
        }

        return $dispatched;
    }

    /**
     * Dispatch notification(s) when an Inspector forwards a test to Expert review.
     */
    public function dispatchTestForwardedByInspector(TestForwardedByInspectorEvent $event): int
    {
        if (!$this->isStorageReady()) {
            return 0;
        }

        $patientHeader = $event->patientHeader;
        $patientHeader->loadMissing('device.location');

        $recipients = $this->recipientResolver->resolveForInspectorForwarded($patientHeader, $event->actor);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $type = 'test.inspector_forwarded';
        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device?->device_code ?? 'Unknown Device';
        $locationName = $patientHeader->device?->location?->name ?? '';
        $actorName = $this->resolveUserDisplayName($event->actor);

        $title = 'Test Forwarded for Expert Review';
        $message = "Test #{$patientHeader->Id} ({$deviceCode}) was forwarded by {$actorName} and is awaiting expert confirmation.";

        $dispatched = 0;
        foreach ($recipients as $recipient) {
            $seed = "{$type}:{$recipient->id}:{$patientHeader->Id}:act-{$event->action->id}";
            $uuid = self::generateDeterministicUuid($seed);

            $payload = new NotificationPayload(
                type: $type,
                category: 'reviews',
                title: $title,
                message: $message,
                priority: 'high',
                action: [
                    'type' => 'navigate',
                    'route' => 'notifications.review',
                    'parameters' => ['notification' => $uuid],
                ],
                data: $this->buildTestMetadata($patientHeader, [
                    'action_id' => (int) $event->action->id,
                    'actor_name' => $actorName,
                    'title_key' => 'notifications.events.test_inspector_forwarded.title',
                    'message_key' => 'notifications.events.test_inspector_forwarded.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'location' => (string) $locationName,
                        'actor' => $actorName,
                    ],
                    'idempotency_key' => $seed,
                ]),
                icon: 'fact-check'
            );

            if ($this->deliver($recipient, $payload, $uuid)) {
                $dispatched++;
            }
        }

        return $dispatched;
    }

    /**
     * Dispatch notification(s) when an Inspector requests a retest (INSPECTOR_REJECT).
     */
    public function dispatchTestRetestRequested(TestRetestRequestedEvent $event): int
    {
        if (!$this->isStorageReady()) {
            return 0;
        }

        $patientHeader = $event->patientHeader;
        $patientHeader->loadMissing('device.location');

        $recipients = $this->recipientResolver->resolveForInspectorRetest($patientHeader, $event->actor);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $type = 'test.inspector_retest';
        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device?->device_code ?? 'Unknown Device';
        $actorName = $this->resolveUserDisplayName($event->actor);

        $title = 'Retest Requested by Inspector';
        $message = "Test #{$patientHeader->Id} ({$deviceCode}) was flagged for retest by {$actorName}. Open to view details and reason.";

        $dispatched = 0;
        foreach ($recipients as $recipient) {
            $seed = "{$type}:{$recipient->id}:{$patientHeader->Id}:act-{$event->action->id}";
            $uuid = self::generateDeterministicUuid($seed);

            $payload = new NotificationPayload(
                type: $type,
                category: 'reviews',
                title: $title,
                message: $message,
                priority: 'urgent',
                action: [
                    'type' => 'navigate',
                    'route' => 'notifications.review',
                    'parameters' => ['notification' => $uuid],
                ],
                data: $this->buildTestMetadata($patientHeader, [
                    'action_id' => (int) $event->action->id,
                    'actor_name' => $actorName,
                    'title_key' => 'notifications.events.test_inspector_retest.title',
                    'message_key' => 'notifications.events.test_inspector_retest.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'actor' => $actorName,
                    ],
                    'idempotency_key' => $seed,
                ]),
                icon: 'replay'
            );

            if ($this->deliver($recipient, $payload, $uuid)) {
                $dispatched++;
            }
        }

        return $dispatched;
    }

    /**
     * Dispatch notification(s) when an Expert confirms a test (EXPERT_CONFIRM).
     */
    public function dispatchTestConfirmedByExpert(TestConfirmedByExpertEvent $event): int
    {
        if (!$this->isStorageReady()) {
            return 0;
        }

        $patientHeader = $event->patientHeader;
        $patientHeader->loadMissing('device.location');

        $recipients = $this->recipientResolver->resolveForExpertDecision($patientHeader, $event->actor);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $type = 'test.expert_confirmed';
        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device?->device_code ?? 'Unknown Device';
        $actorName = $this->resolveUserDisplayName($event->actor);

        $title = 'Test Confirmed by Expert';
        $message = "Test #{$patientHeader->Id} ({$deviceCode}) was confirmed by {$actorName} and queued for HIS dispatch.";

        $dispatched = 0;
        foreach ($recipients as $recipient) {
            $seed = "{$type}:{$recipient->id}:{$patientHeader->Id}:act-{$event->action->id}";
            $uuid = self::generateDeterministicUuid($seed);

            $payload = new NotificationPayload(
                type: $type,
                category: 'decisions',
                title: $title,
                message: $message,
                priority: 'normal',
                action: [
                    'type' => 'navigate',
                    'route' => 'notifications.review',
                    'parameters' => ['notification' => $uuid],
                ],
                data: $this->buildTestMetadata($patientHeader, [
                    'action_id' => (int) $event->action->id,
                    'actor_name' => $actorName,
                    'decision' => 'confirmed',
                    'title_key' => 'notifications.events.test_expert_confirmed.title',
                    'message_key' => 'notifications.events.test_expert_confirmed.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'actor' => $actorName,
                    ],
                    'idempotency_key' => $seed,
                ]),
                icon: 'check-circle'
            );

            if ($this->deliver($recipient, $payload, $uuid)) {
                $dispatched++;
            }
        }

        return $dispatched;
    }

    /**
     * Dispatch notification(s) when an Expert rejects a test (EXPERT_REJECT).
     */
    public function dispatchTestRejectedByExpert(TestRejectedByExpertEvent $event): int
    {
        if (!$this->isStorageReady()) {
            return 0;
        }

        $patientHeader = $event->patientHeader;
        $patientHeader->loadMissing('device.location');

        $recipients = $this->recipientResolver->resolveForExpertDecision($patientHeader, $event->actor);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $type = 'test.expert_rejected';
        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device?->device_code ?? 'Unknown Device';
        $actorName = $this->resolveUserDisplayName($event->actor);

        $title = 'Test Rejected by Expert';
        $message = "Test #{$patientHeader->Id} ({$deviceCode}) was rejected by {$actorName}. Open to review decision details.";

        $dispatched = 0;
        foreach ($recipients as $recipient) {
            $seed = "{$type}:{$recipient->id}:{$patientHeader->Id}:act-{$event->action->id}";
            $uuid = self::generateDeterministicUuid($seed);

            $payload = new NotificationPayload(
                type: $type,
                category: 'decisions',
                title: $title,
                message: $message,
                priority: 'urgent',
                action: [
                    'type' => 'navigate',
                    'route' => 'notifications.review',
                    'parameters' => ['notification' => $uuid],
                ],
                data: $this->buildTestMetadata($patientHeader, [
                    'action_id' => (int) $event->action->id,
                    'actor_name' => $actorName,
                    'decision' => 'rejected',
                    'title_key' => 'notifications.events.test_expert_rejected.title',
                    'message_key' => 'notifications.events.test_expert_rejected.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'actor' => $actorName,
                    ],
                    'idempotency_key' => $seed,
                ]),
                icon: 'x-circle'
            );

            if ($this->deliver($recipient, $payload, $uuid)) {
                $dispatched++;
            }
        }

        return $dispatched;
    }

    /**
     * Dispatch notification(s) when an Employee uploads a test attachment.
     */
    public function dispatchTestFileUploaded(TestFileUploadedEvent $event): int
    {
        if (!$this->isStorageReady()) {
            return 0;
        }

        $patientHeader = $event->patientHeader;
        $patientHeader->loadMissing('device.location');

        $recipients = $this->recipientResolver->resolveForTestFileUploaded($patientHeader, $event->actor);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $type = 'test.file_uploaded';
        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device?->device_code ?? 'Unknown Device';
        $actorName = $this->resolveUserDisplayName($event->actor);

        $title = 'Test Document Attached';
        $message = "{$actorName} attached a report document to Test #{$patientHeader->Id} ({$deviceCode}).";

        $dispatched = 0;
        foreach ($recipients as $recipient) {
            $seed = "{$type}:{$recipient->id}:{$patientHeader->Id}:file-{$event->file->id}";
            $uuid = self::generateDeterministicUuid($seed);

            $payload = new NotificationPayload(
                type: $type,
                category: 'tests',
                title: $title,
                message: $message,
                priority: 'low',
                action: [
                    'type' => 'navigate',
                    'route' => 'notifications.review',
                    'parameters' => ['notification' => $uuid],
                ],
                data: $this->buildTestMetadata($patientHeader, [
                    'file_id' => (int) $event->file->id,
                    'actor_name' => $actorName,
                    'title_key' => 'notifications.events.test_file_uploaded.title',
                    'message_key' => 'notifications.events.test_file_uploaded.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'actor' => $actorName,
                    ],
                    'idempotency_key' => $seed,
                ]),
                icon: 'file-text'
            );

            if ($this->deliver($recipient, $payload, $uuid)) {
                $dispatched++;
            }
        }

        return $dispatched;
    }

    /**
     * Dispatch notification(s) when HIS dispatch fails permanently (FailedToSend).
     */
    public function dispatchHisDispatchFailed(TestHisDispatchFailedEvent $event): int
    {
        if (!$this->isStorageReady()) {
            return 0;
        }

        $patientHeader = $event->patientHeader;
        $patientHeader->loadMissing('device.location');

        $recipients = $this->recipientResolver->resolveForHisDispatchFailed($patientHeader);
        if ($recipients->isEmpty()) {
            return 0;
        }

        $type = 'test.his_failed';
        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device?->device_code ?? 'Unknown Device';

        $title = 'HIS Dispatch Failed';
        $message = "Test #{$patientHeader->Id} ({$deviceCode}) failed to dispatch to HIS after retry attempts.";

        $dispatched = 0;
        foreach ($recipients as $recipient) {
            $seed = "{$type}:{$recipient->id}:{$patientHeader->Id}";
            $uuid = self::generateDeterministicUuid($seed);

            $payload = new NotificationPayload(
                type: $type,
                category: 'system',
                title: $title,
                message: $message,
                priority: 'urgent',
                action: [
                    'type' => 'navigate',
                    'route' => 'notifications.review',
                    'parameters' => ['notification' => $uuid],
                ],
                data: $this->buildTestMetadata($patientHeader, [
                    'title_key' => 'notifications.events.test_his_failed.title',
                    'message_key' => 'notifications.events.test_his_failed.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                    ],
                    'idempotency_key' => $seed,
                ]),
                icon: 'alert-triangle'
            );

            if ($this->deliver($recipient, $payload, $uuid)) {
                $dispatched++;
            }
        }

        return $dispatched;
    }

    /**
     * Backfill / push notifications for an existing historical PatientHeader record
     * based on its current status using the exact same recipient scoping, payload contract,
     * and deterministic UUID deduplication as live workflow events.
     *
     * @return array{type: ?string, recipients: int, created: int, duplicates: int}
     */
    public function backfillForTest(
        PatientHeader $patientHeader,
        bool $dryRun = false,
        bool $preserveTimestamps = true,
        bool $markDecidedRead = false
    ): array {
        if (!$this->isStorageReady()) {
            return ['type' => null, 'recipients' => 0, 'created' => 0, 'duplicates' => 0];
        }

        $patientHeader->loadMissing([
            'device.location',
            'latestInspectorAction.user.reference',
            'latestSupervisorAction.user.reference',
        ]);

        $status = (string) $patientHeader->Status;
        $spec = $this->resolveBackfillSpec($patientHeader, $status);

        if ($spec === null) {
            return ['type' => null, 'recipients' => 0, 'created' => 0, 'duplicates' => 0];
        }

        /** @var Collection<int, User> $recipients */
        $recipients = $spec['recipients'];
        if ($recipients->isEmpty()) {
            return [
                'type' => $spec['type'],
                'recipients' => 0,
                'created' => 0,
                'duplicates' => 0,
            ];
        }

        $occurredAt = $preserveTimestamps ? $spec['occurred_at'] : null;
        $shouldMarkRead = $markDecidedRead && $spec['is_decided'];

        $created = 0;
        $duplicates = 0;

        foreach ($recipients as $recipient) {
            $seed = $spec['seed_builder']($recipient);
            $uuid = self::generateDeterministicUuid($seed);

            if ($dryRun) {
                if (
                    isset($this->dispatchedInLifecycle[$uuid])
                    || AppNotification::query()->where('id', $uuid)->exists()
                ) {
                    $duplicates++;
                } else {
                    $created++;
                }
                continue;
            }

            $payload = new NotificationPayload(
                type: $spec['type'],
                category: $spec['category'],
                title: $spec['title'],
                message: $spec['message'],
                priority: $spec['priority'],
                action: [
                    'type' => 'navigate',
                    'route' => 'notifications.review',
                    'parameters' => ['notification' => $uuid],
                ],
                data: $this->buildTestMetadata($patientHeader, array_merge($spec['extra_data'], [
                    'idempotency_key' => $seed,
                    'backfilled' => true,
                ])),
                icon: $spec['icon']
            );

            if ($this->deliver($recipient, $payload, $uuid, $occurredAt, $shouldMarkRead, syncDelivery: true)) {
                $created++;
            } else {
                $duplicates++;
            }
        }

        return [
            'type' => $spec['type'],
            'recipients' => $recipients->count(),
            'created' => $created,
            'duplicates' => $duplicates,
        ];
    }

    /**
     * Resolve backfill notification specification for a given historical PatientHeader status.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveBackfillSpec(PatientHeader $patientHeader, string $status): ?array
    {
        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device?->device_code ?? 'Unknown Device';
        $locationName = $patientHeader->device?->location?->name ?? '';
        $locationSuffix = $locationName !== '' ? " at {$locationName}" : '';
        $headerCreatedAt = $this->parseSafeCarbon($patientHeader->CreatedAt ?? $patientHeader->DateTime);

        if (in_array($status, ['Imported', 'Awaiting Inspection'], true)) {
            $type = 'test.imported';
            return [
                'type' => $type,
                'category' => 'tests',
                'priority' => 'normal',
                'icon' => 'flask',
                'is_decided' => false,
                'title' => 'New Test Ready for Review',
                'message' => "Test #{$patientHeader->Id} from device {$deviceCode}{$locationSuffix} is ready for review.",
                'recipients' => $this->recipientResolver->resolveForTestImported($patientHeader),
                'occurred_at' => $headerCreatedAt,
                'seed_builder' => fn (User $r) => "{$type}:{$r->id}:{$patientHeader->Id}",
                'extra_data' => [
                    'title_key' => 'notifications.events.test_imported.title',
                    'message_key' => 'notifications.events.test_imported.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'location' => (string) $locationName,
                    ],
                ],
            ];
        }

        if ($status === 'Blocked') {
            $type = 'test.blocked';
            return [
                'type' => $type,
                'category' => 'tests',
                'priority' => 'high',
                'icon' => 'shield-alert',
                'is_decided' => false,
                'title' => 'Test Blocked from Inactive Device',
                'message' => "Test #{$patientHeader->Id} from inactive device {$deviceCode}{$locationSuffix} was blocked on import.",
                'recipients' => $this->recipientResolver->resolveForTestImported($patientHeader),
                'occurred_at' => $headerCreatedAt,
                'seed_builder' => fn (User $r) => "{$type}:{$r->id}:{$patientHeader->Id}",
                'extra_data' => [
                    'title_key' => 'notifications.events.test_blocked.title',
                    'message_key' => 'notifications.events.test_blocked.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'location' => (string) $locationName,
                    ],
                ],
            ];
        }

        if (in_array($status, ['Inspector Accepted', 'Awaiting Supervisor'], true)) {
            $type = 'test.inspector_forwarded';
            $action = $patientHeader->latestInspectorAction;
            $actor = $action?->user;
            $actorName = $actor ? $this->resolveUserDisplayName($actor) : 'Inspector';
            $qualifier = $action ? "act-{$action->id}" : 'backfill';

            return [
                'type' => $type,
                'category' => 'reviews',
                'priority' => 'high',
                'icon' => 'fact-check',
                'is_decided' => false,
                'title' => 'Test Forwarded for Expert Review',
                'message' => "Test #{$patientHeader->Id} ({$deviceCode}) was forwarded by {$actorName} and is awaiting expert confirmation.",
                'recipients' => $this->recipientResolver->resolveForInspectorForwarded($patientHeader, $actor),
                'occurred_at' => $this->parseSafeCarbon($action?->created_at) ?? $headerCreatedAt,
                'seed_builder' => fn (User $r) => "{$type}:{$r->id}:{$patientHeader->Id}:{$qualifier}",
                'extra_data' => array_filter([
                    'action_id' => $action ? (int) $action->id : null,
                    'actor_name' => $actorName,
                    'title_key' => 'notifications.events.test_inspector_forwarded.title',
                    'message_key' => 'notifications.events.test_inspector_forwarded.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'location' => (string) $locationName,
                        'actor' => $actorName,
                    ],
                ], fn ($v) => $v !== null),
            ];
        }

        if ($status === 'FailedToSend') {
            $type = 'test.his_failed';
            $action = $patientHeader->latestSupervisorAction;

            return [
                'type' => $type,
                'category' => 'system',
                'priority' => 'urgent',
                'icon' => 'alert-triangle',
                'is_decided' => false,
                'title' => 'HIS Dispatch Failed',
                'message' => "Test #{$patientHeader->Id} ({$deviceCode}) failed to dispatch to HIS after retry attempts.",
                'recipients' => $this->recipientResolver->resolveForHisDispatchFailed($patientHeader),
                'occurred_at' => $this->parseSafeCarbon($patientHeader->UpdatedAt ?? $action?->created_at) ?? $headerCreatedAt,
                'seed_builder' => fn (User $r) => "{$type}:{$r->id}:{$patientHeader->Id}",
                'extra_data' => [
                    'title_key' => 'notifications.events.test_his_failed.title',
                    'message_key' => 'notifications.events.test_his_failed.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                    ],
                ],
            ];
        }

        if ($status === 'Inspector Rejected') {
            $type = 'test.inspector_retest';
            $action = $patientHeader->latestInspectorAction;
            $actor = $action?->user;
            $actorName = $actor ? $this->resolveUserDisplayName($actor) : 'Inspector';
            $qualifier = $action ? "act-{$action->id}" : 'backfill';

            return [
                'type' => $type,
                'category' => 'reviews',
                'priority' => 'urgent',
                'icon' => 'replay',
                'is_decided' => true,
                'title' => 'Retest Requested by Inspector',
                'message' => "Test #{$patientHeader->Id} ({$deviceCode}) was flagged for retest by {$actorName}. Open to view details and reason.",
                'recipients' => $this->recipientResolver->resolveForInspectorRetest($patientHeader, $actor),
                'occurred_at' => $this->parseSafeCarbon($action?->created_at) ?? $headerCreatedAt,
                'seed_builder' => fn (User $r) => "{$type}:{$r->id}:{$patientHeader->Id}:{$qualifier}",
                'extra_data' => array_filter([
                    'action_id' => $action ? (int) $action->id : null,
                    'actor_name' => $actorName,
                    'title_key' => 'notifications.events.test_inspector_retest.title',
                    'message_key' => 'notifications.events.test_inspector_retest.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'actor' => $actorName,
                    ],
                ], fn ($v) => $v !== null),
            ];
        }

        if (in_array($status, ['Confirmed', 'SentToHIS'], true)) {
            $type = 'test.expert_confirmed';
            $action = $patientHeader->latestSupervisorAction;
            $actor = $action?->user;
            $actorName = $actor ? $this->resolveUserDisplayName($actor) : 'Expert';
            $qualifier = $action ? "act-{$action->id}" : 'backfill';

            return [
                'type' => $type,
                'category' => 'decisions',
                'priority' => 'normal',
                'icon' => 'check-circle',
                'is_decided' => true,
                'title' => 'Test Confirmed by Expert',
                'message' => "Test #{$patientHeader->Id} ({$deviceCode}) was confirmed by {$actorName} and queued for HIS dispatch.",
                'recipients' => $this->recipientResolver->resolveForExpertDecision($patientHeader, $actor),
                'occurred_at' => $this->parseSafeCarbon($action?->created_at) ?? $headerCreatedAt,
                'seed_builder' => fn (User $r) => "{$type}:{$r->id}:{$patientHeader->Id}:{$qualifier}",
                'extra_data' => array_filter([
                    'action_id' => $action ? (int) $action->id : null,
                    'actor_name' => $actorName,
                    'decision' => 'confirmed',
                    'title_key' => 'notifications.events.test_expert_confirmed.title',
                    'message_key' => 'notifications.events.test_expert_confirmed.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'actor' => $actorName,
                    ],
                ], fn ($v) => $v !== null),
            ];
        }

        if ($status === 'Supervisor Rejected') {
            $type = 'test.expert_rejected';
            $action = $patientHeader->latestSupervisorAction;
            $actor = $action?->user;
            $actorName = $actor ? $this->resolveUserDisplayName($actor) : 'Expert';
            $qualifier = $action ? "act-{$action->id}" : 'backfill';

            return [
                'type' => $type,
                'category' => 'decisions',
                'priority' => 'urgent',
                'icon' => 'x-circle',
                'is_decided' => true,
                'title' => 'Test Rejected by Expert',
                'message' => "Test #{$patientHeader->Id} ({$deviceCode}) was rejected by {$actorName}. Open to review decision details.",
                'recipients' => $this->recipientResolver->resolveForExpertDecision($patientHeader, $actor),
                'occurred_at' => $this->parseSafeCarbon($action?->created_at) ?? $headerCreatedAt,
                'seed_builder' => fn (User $r) => "{$type}:{$r->id}:{$patientHeader->Id}:{$qualifier}",
                'extra_data' => array_filter([
                    'action_id' => $action ? (int) $action->id : null,
                    'actor_name' => $actorName,
                    'decision' => 'rejected',
                    'title_key' => 'notifications.events.test_expert_rejected.title',
                    'message_key' => 'notifications.events.test_expert_rejected.message',
                    'message_params' => [
                        'testId' => (int) $patientHeader->Id,
                        'deviceCode' => (string) $deviceCode,
                        'actor' => $actorName,
                    ],
                ], fn ($v) => $v !== null),
            ];
        }

        return null;
    }

    protected function parseSafeCarbon(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::make($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Guard against pre-migration environments or isolated partial-schema tests.
     */
    protected function isStorageReady(): bool
    {
        return Schema::hasTable('notifications');
    }

    /**
     * Deliver a generic HealGen notification safely with two-layer idempotency deduplication.
     */
    protected function deliver(
        User $recipient,
        NotificationPayload $payload,
        string $deterministicUuid,
        ?Carbon $occurredAt = null,
        bool $markAsRead = false,
        bool $syncDelivery = false
    ): bool {
        if (!$this->isStorageReady()) {
            return false;
        }

        if (isset($this->dispatchedInLifecycle[$deterministicUuid])) {
            Log::info("NotificationDispatcher: Suppressed duplicate in-lifecycle dispatch [{$deterministicUuid}] for recipient [{$recipient->id}].");
            return false;
        }

        if (AppNotification::query()->where('id', $deterministicUuid)->exists()) {
            Log::info("NotificationDispatcher: Suppressed duplicate notification [{$deterministicUuid}] of type [{$payload->type}] for recipient [{$recipient->id}].");
            return false;
        }

        $this->dispatchedInLifecycle[$deterministicUuid] = true;

        try {
            $notification = new GenericHealGenNotification($payload);
            $notification->id = $deterministicUuid;

            if ($syncDelivery) {
                $recipient->notifyNow($notification);
            } else {
                $recipient->notify($notification);
            }

            if ($occurredAt !== null || $markAsRead) {
                $record = AppNotification::query()->find($deterministicUuid);
                if ($record) {
                    $updates = [];
                    if ($occurredAt !== null) {
                        $updates['created_at'] = $occurredAt;
                        $updates['updated_at'] = $occurredAt;
                    }
                    if ($markAsRead) {
                        $updates['read_at'] = $occurredAt ?? now();
                    }

                    AppNotification::withoutTimestamps(function () use ($record, $updates) {
                        $record->forceFill($updates)->save();
                    });
                }
            }

            return true;
        } catch (\Throwable $e) {
            unset($this->dispatchedInLifecycle[$deterministicUuid]);
            Log::error("NotificationDispatcher: Failed delivering notification [{$payload->type}] to recipient [{$recipient->id}]: " . $e->getMessage(), [
                'exception' => $e,
                'type' => $payload->type,
                'recipient_id' => $recipient->id,
                'uuid' => $deterministicUuid,
            ]);
            throw $e;
        }
    }

    /**
     * Build privacy-safe operational metadata linking the notification to PatientHeader.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    protected function buildTestMetadata(PatientHeader $patientHeader, array $extra = []): array
    {
        return array_merge([
            'entity_type' => 'PatientHeader',
            'patient_header_id' => (int) $patientHeader->Id,
            'device_id' => $patientHeader->DeviceId ? (int) $patientHeader->DeviceId : null,
            'device_code' => $patientHeader->DeviceCode ?? $patientHeader->device?->device_code,
            'location_id' => $patientHeader->device?->location_id ? (int) $patientHeader->device->location_id : null,
            'location_name' => $patientHeader->device?->location?->name,
            'status_at_dispatch' => (string) $patientHeader->Status,
        ], $extra);
    }

    protected function resolveUserDisplayName(User $user): string
    {
        $ref = $user->relationLoaded('reference') ? $user->reference : $user->reference()->first();
        if ($ref) {
            $fullName = trim(($ref->first_name ?? '') . ' ' . ($ref->last_name ?? ''));
            if ($fullName !== '') {
                return $fullName;
            }
        }

        return (string) ($user->email ?? "User #{$user->id}");
    }

    /**
     * Clear lifecycle cache (primarily for tests).
     */
    public function resetLifecycleCache(): void
    {
        $this->dispatchedInLifecycle = [];
    }

    /**
     * Generate a deterministic Version 4 compliant UUID from a stable seed.
     */
    public static function generateDeterministicUuid(string $seed): string
    {
        $hash = md5($seed);

        return sprintf(
            '%08s-%04s-4%03s-%04x-%012s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            hexdec(substr($hash, 16, 4)) & 0x3fff | 0x8000,
            substr($hash, 20, 12)
        );
    }
}
