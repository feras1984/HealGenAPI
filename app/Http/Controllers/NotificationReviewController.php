<?php

namespace App\Http\Controllers;

use App\Facades\PatientService\PatientHeaderService;
use App\Models\AppNotification;
use App\Models\PatientHeader;
use App\Models\User;
use App\Services\InspectorService\InspectorService;
use App\Services\NotificationService\NotificationFormatter;
use App\Services\PatientService\PatientAccessAuthorizer;
use App\Services\SupervisorService\SupervisorService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class NotificationReviewController extends Controller
{
    public function __construct(
        private PatientAccessAuthorizer $patientAccessAuthorizer
    ) {
    }

    /**
     * Dedicated notification review page: /{locale}/notifications/{notification}.
     * Note: HealGen's Language middleware forgets the 'locale' route parameter before reaching controllers.
     */
    public function show(Request $request, string $notification): Response
    {
        if (!Str::isUuid($notification)) {
            abort(404, 'Notification not found.');
        }

        $user = $request->user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        /** @var AppNotification|null $notificationRecord */
        $notificationRecord = $user->notifications()->where('id', $notification)->first();
        if (!$notificationRecord) {
            abort(404, 'Notification not found.');
        }

        $this->authorize('view', $notificationRecord);

        $patientHeaderId = $notificationRecord->getPatientHeaderId();
        $patient = null;

        if ($patientHeaderId !== null) {
            $patient = PatientHeader::with([
                'device.location',
                'device.deviceType',
                'tests.drug',
                'file',
                'latestInspectorAction.user.reference',
                'latestSupervisorAction.user.reference',
                'actions.user.reference',
            ])->find($patientHeaderId);
        }

        // If the linked test record exists, enforce live role/location/device access BEFORE rendering or marking read
        if ($patient !== null) {
            $this->patientAccessAuthorizer->authorize($user, $patient, false);
        }

        // Mark notification as read atomically on valid page open (never mutates test status)
        if ($notificationRecord->read_at === null) {
            $notificationRecord->forceFill(['read_at' => now()])->save();
        }

        $unreadCount = $user->unreadNotifications()->count();

        if ($patient === null) {
            return Inertia::render('Admin/Notification/NotificationReview', [
                'notification' => NotificationFormatter::format($notificationRecord),
                'patient' => null,
                'testState' => 'unavailable',
                'availableActions' => $this->emptyActions(),
                'unreadCount' => $unreadCount,
            ]);
        }

        $availableActions = $this->computeAvailableActions($user, $patient);
        $testState = $this->resolveTestState($user, $patient, $availableActions);

        return Inertia::render('Admin/Notification/NotificationReview', [
            'notification' => NotificationFormatter::format($notificationRecord),
            'patient' => PatientHeaderService::mapPatientModel($patient),
            'testState' => $testState,
            'availableActions' => $availableActions,
            'unreadCount' => $unreadCount,
        ]);
    }

    /**
     * Compute authoritative, role- and status-aware UI action flags strictly on the backend.
     *
     * @return array<string, bool>
     */
    protected function computeAvailableActions(User $user, PatientHeader $patient): array
    {
        $role = $this->patientAccessAuthorizer->resolveRole($user);

        $isInspectorPending = in_array($patient->Status, InspectorService::PENDING_STATUSES, true);
        $isExpertPending = in_array($patient->Status, SupervisorService::PENDING_STATUSES, true);

        $canInspectorAction = $isInspectorPending
            && in_array($role, ['inspector', 'administrator'], true)
            && $this->patientAccessAuthorizer->canInspectTest($user, $patient);

        $canExpertAction = $isExpertPending
            && in_array($role, ['expert', 'administrator'], true);

        return [
            'canInspectorForward' => $canInspectorAction,
            'canInspectorRetest' => $canInspectorAction,
            'canExpertConfirm' => $canExpertAction,
            'canExpertReject' => $canExpertAction,
            'canExpertReview' => $canExpertAction,
            'canManageAttachment' => $this->patientAccessAuthorizer->canWriteAttachment($user, $patient),
        ];
    }

    /**
     * Classify the live state of the test relative to the viewing user.
     *
     * @param array<string, bool> $availableActions
     */
    protected function resolveTestState(User $user, PatientHeader $patient, array $availableActions): string
    {
        if (
            $availableActions['canInspectorForward']
            || $availableActions['canInspectorRetest']
            || $availableActions['canExpertConfirm']
            || $availableActions['canExpertReject']
        ) {
            return 'actionable';
        }

        $role = $this->patientAccessAuthorizer->resolveRole($user);

        $decidedStatuses = [
            'Confirmed',
            'SentToHIS',
            'FailedToSend',
            'Supervisor Rejected',
            'Inspector Rejected',
        ];

        if (in_array($patient->Status, $decidedStatuses, true)) {
            return 'already_decided';
        }

        if ($role === 'inspector' && in_array($patient->Status, SupervisorService::INSPECTOR_FORWARDED_STATUSES, true)) {
            return 'already_decided';
        }

        return 'read_only';
    }

    /**
     * @return array<string, bool>
     */
    protected function emptyActions(): array
    {
        return [
            'canInspectorForward' => false,
            'canInspectorRetest' => false,
            'canExpertConfirm' => false,
            'canExpertReject' => false,
            'canExpertReview' => false,
            'canManageAttachment' => false,
        ];
    }
}
