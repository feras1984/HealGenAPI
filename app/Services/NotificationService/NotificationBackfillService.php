<?php

namespace App\Services\NotificationService;

use App\Models\PatientHeader;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class NotificationBackfillService
{
    public const PENDING_STATUSES = [
        'Imported',
        'Awaiting Inspection',
        'Inspector Accepted',
        'Awaiting Supervisor',
        'Blocked',
        'FailedToSend',
    ];

    public const DECIDED_STATUSES = [
        'Inspector Rejected',
        'Confirmed',
        'SentToHIS',
        'Supervisor Rejected',
    ];

    public function __construct(
        protected NotificationDispatcher $dispatcher
    ) {
    }

    /**
     * Backfill notifications for existing historical PatientHeader records.
     *
     * Supported options:
     * - scope: 'pending' | 'all' (default: 'pending')
     * - statuses: array<int, string> (optional explicit status list overriding scope)
     * - since: ?string (YYYY-MM-DD or parseable date lower bound on CreatedAt)
     * - days: ?int (rolling lookback window in days on CreatedAt)
     * - limit: ?int (maximum number of tests to scan)
     * - chunk: int (chunk size for chunkById, default: 200)
     * - dryRun: bool (simulate without writing rows, default: false)
     * - markDecidedRead: bool (mark already-decided notifications read, default: false)
     * - preserveTimestamps: bool (preserve test/action created_at, default: true)
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function backfill(array $options = []): array
    {
        if (!Schema::hasTable('notifications')) {
            throw new \RuntimeException('The notifications table does not exist. Run php artisan migrate first.');
        }

        $scope = strtolower(trim((string) ($options['scope'] ?? 'pending')));
        if (!in_array($scope, ['pending', 'all'], true)) {
            throw new InvalidArgumentException("Invalid scope '{$scope}'. Allowed values: pending, all.");
        }

        $statuses = $this->resolveTargetStatuses($scope, $options['statuses'] ?? []);
        $since = $this->resolveSinceDate($options['since'] ?? null, $options['days'] ?? null);
        $limit = isset($options['limit']) && $options['limit'] !== null ? max(1, (int) $options['limit']) : null;
        $chunkSize = max(1, min(1000, (int) ($options['chunk'] ?? 200)));
        $dryRun = (bool) ($options['dryRun'] ?? false);
        $markDecidedRead = (bool) ($options['markDecidedRead'] ?? false);
        $preserveTimestamps = array_key_exists('preserveTimestamps', $options)
            ? (bool) $options['preserveTimestamps']
            : true;

        $query = PatientHeader::query()
            ->with([
                'device.location',
                'latestInspectorAction.user.reference',
                'latestSupervisorAction.user.reference',
            ])
            ->whereIn('Status', $statuses);

        if ($since !== null) {
            $query->where('CreatedAt', '>=', $since);
        }

        $stats = [
            'dryRun' => $dryRun,
            'scope' => $scope,
            'statuses' => $statuses,
            'since' => $since?->toDateTimeString(),
            'testsScanned' => 0,
            'testsEligible' => 0,
            'testsWithoutRecipients' => 0,
            'notificationsCreated' => 0,
            'duplicatesSkipped' => 0,
            'byType' => [],
        ];

        $query->chunkById($chunkSize, function ($headers) use (
            &$stats,
            $limit,
            $dryRun,
            $preserveTimestamps,
            $markDecidedRead
        ) {
            foreach ($headers as $header) {
                if ($limit !== null && $stats['testsScanned'] >= $limit) {
                    return false;
                }

                $stats['testsScanned']++;

                $result = $this->dispatcher->backfillForTest(
                    $header,
                    dryRun: $dryRun,
                    preserveTimestamps: $preserveTimestamps,
                    markDecidedRead: $markDecidedRead
                );

                if ($result['type'] === null) {
                    continue;
                }

                $stats['testsEligible']++;

                if ($result['recipients'] === 0) {
                    $stats['testsWithoutRecipients']++;
                    continue;
                }

                $stats['notificationsCreated'] += $result['created'];
                $stats['duplicatesSkipped'] += $result['duplicates'];

                $type = $result['type'];
                if (!isset($stats['byType'][$type])) {
                    $stats['byType'][$type] = [
                        'tests' => 0,
                        'created' => 0,
                        'duplicates' => 0,
                    ];
                }

                $stats['byType'][$type]['tests']++;
                $stats['byType'][$type]['created'] += $result['created'];
                $stats['byType'][$type]['duplicates'] += $result['duplicates'];
            }

            return true;
        }, 'Id');

        return $stats;
    }

    /**
     * @param array<int, string> $explicitStatuses
     * @return array<int, string>
     */
    protected function resolveTargetStatuses(string $scope, array $explicitStatuses): array
    {
        $allAllowed = array_merge(self::PENDING_STATUSES, self::DECIDED_STATUSES);

        $cleaned = array_values(array_unique(array_filter(array_map(
            fn ($s) => trim((string) $s),
            $explicitStatuses
        ), fn ($s) => $s !== '')));

        if (!empty($cleaned)) {
            foreach ($cleaned as $status) {
                if (!in_array($status, $allAllowed, true)) {
                    throw new InvalidArgumentException(
                        "Unsupported status '{$status}'. Allowed statuses: " . implode(', ', $allAllowed)
                    );
                }
            }

            return $cleaned;
        }

        return $scope === 'all' ? $allAllowed : self::PENDING_STATUSES;
    }

    protected function resolveSinceDate(?string $since, mixed $days): ?Carbon
    {
        if ($since !== null && trim($since) !== '') {
            try {
                return Carbon::parse($since)->startOfDay();
            } catch (\Throwable) {
                throw new InvalidArgumentException("Invalid --since date value: '{$since}'. Expected format: YYYY-MM-DD.");
            }
        }

        if ($days !== null && $days !== '') {
            $daysInt = (int) $days;
            if ($daysInt < 1) {
                throw new InvalidArgumentException('The --days option must be a positive integer.');
            }

            return Carbon::now()->subDays($daysInt);
        }

        return null;
    }
}
