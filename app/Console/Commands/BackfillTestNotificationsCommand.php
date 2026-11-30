<?php

namespace App\Console\Commands;

use App\Services\NotificationService\NotificationBackfillService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class BackfillTestNotificationsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'notifications:backfill-tests
        {--scope=pending : Target test scope: "pending" (actionable/open) or "all" (includes decided/historical)}
        {--status=* : Explicit PatientHeader status(es) to include (overrides --scope)}
        {--since= : Include only tests created on or after this date (YYYY-MM-DD)}
        {--days= : Include only tests created within the last N days}
        {--limit= : Maximum number of tests to scan}
        {--chunk=200 : Number of PatientHeader records processed per chunk}
        {--mark-decided-read : Mark backfilled notifications for already-decided tests as read}
        {--no-preserve-timestamps : Use current time instead of original test/action timestamps}
        {--dry-run : Preview counts without inserting any notification rows}';

    /**
     * The console command description.
     */
    protected $description = 'Push idempotent notifications for existing PatientHeader test records without altering test statuses or audit logs.';

    public function handle(NotificationBackfillService $backfillService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $preserveTimestamps = !$this->option('no-preserve-timestamps');

        try {
            $stats = $backfillService->backfill([
                'scope' => (string) $this->option('scope'),
                'statuses' => (array) $this->option('status'),
                'since' => $this->option('since'),
                'days' => $this->option('days'),
                'limit' => $this->option('limit'),
                'chunk' => (int) $this->option('chunk'),
                'dryRun' => $dryRun,
                'markDecidedRead' => (bool) $this->option('mark-decided-read'),
                'preserveTimestamps' => $preserveTimestamps,
            ]);
        } catch (InvalidArgumentException|\RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('DRY RUN MODE — No notification rows were inserted.');
        }

        $this->info('Test notification backfill summary:');
        $this->table(
            ['Metric', 'Value'],
            [
                ['Mode', $dryRun ? 'Dry Run (Preview)' : 'Live Execution'],
                ['Scope', $stats['scope']],
                ['Statuses Included', implode(', ', $stats['statuses'])],
                ['Since Filter', $stats['since'] ?? 'All time'],
                ['Tests Scanned', (string) $stats['testsScanned']],
                ['Tests Eligible', (string) $stats['testsEligible']],
                ['Tests With No Active Recipients', (string) $stats['testsWithoutRecipients']],
                ['Notifications ' . ($dryRun ? 'To Create' : 'Created'), (string) $stats['notificationsCreated']],
                ['Duplicates Skipped', (string) $stats['duplicatesSkipped']],
            ]
        );

        if (!empty($stats['byType'])) {
            $rows = [];
            foreach ($stats['byType'] as $type => $counts) {
                $rows[] = [
                    $type,
                    (string) $counts['tests'],
                    (string) $counts['created'],
                    (string) $counts['duplicates'],
                ];
            }

            $this->newLine();
            $this->info('Breakdown by notification type:');
            $this->table(
                ['Type', 'Tests', $dryRun ? 'To Create' : 'Created', 'Duplicates Skipped'],
                $rows
            );
        }

        return self::SUCCESS;
    }
}
