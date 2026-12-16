<?php

namespace App\Console\Commands;

use App\Exceptions\DrugConfigurationIntegrityException;
use App\Services\PatientService\PatientTestDrugSnapshotBackfillService;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

class BackfillPatientTestDrugSnapshotsCommand extends Command
{
    protected $signature = 'patient-tests:backfill-drug-snapshots
        {--dry-run : Preview matchable and unmatched counts without modifying any records}
        {--before= : Only backfill rows with CreatedAt earlier than this datetime (e.g. "2026-12-16 00:00:00")}
        {--max-id= : Only backfill rows with PatientTests.Id less than or equal to this value}';

    protected $description = 'Idempotently backfill historical PatientTests.DrugName and PatientTests.CutOff snapshots from dbo.drugs for rows where DrugName IS NULL.';

    public function handle(PatientTestDrugSnapshotBackfillService $backfillService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $beforeOption = $this->option('before');
        $maxIdOption = $this->option('max-id');

        $before = is_string($beforeOption) && trim($beforeOption) !== '' ? trim($beforeOption) : null;
        $maxId = null;

        if ($maxIdOption !== null && $maxIdOption !== '') {
            if (!is_numeric($maxIdOption) || (string) (int) $maxIdOption !== trim((string) $maxIdOption) || (int) $maxIdOption <= 0) {
                $this->error('The --max-id option must be a positive integer.');

                return self::FAILURE;
            }
            $maxId = (int) $maxIdOption;
        }

        try {
            $stats = $backfillService->backfill($dryRun, $before, $maxId);
        } catch (DrugConfigurationIntegrityException | InvalidArgumentException | RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('DRY RUN MODE — No PatientTests records were modified.');
        }

        $this->info('PatientTests DrugName & CutOff snapshot backfill summary:');
        $summaryRows = [
            ['Mode', $dryRun ? 'Dry Run (Preview)' : 'Live Execution'],
            ['Total PatientTests Records', (string) $stats['totalRecords']],
            ['Already Populated Before Run', (string) $stats['alreadyPopulated']],
            ['Pending Rows In Scope (DrugName IS NULL)', (string) $stats['pendingInScope']],
            [$dryRun ? 'Matchable Rows (To Update)' : 'Newly Updated Rows', (string) $stats['newlyUpdated']],
            ['Total Populated After Run', (string) $stats['totalPopulated']],
            ['Unmatched Rows (Left NULL)', (string) $stats['unmatchedCount']],
            ['NULL / Empty Substance Rows', (string) $stats['nullOrEmptyCount']],
        ];

        if ($stats['before'] !== null) {
            $summaryRows[] = ['Filter: CreatedAt <', $stats['before']];
        }
        if ($stats['maxId'] !== null) {
            $summaryRows[] = ['Filter: Id <=', (string) $stats['maxId']];
        }

        $this->table(['Metric', 'Value'], $summaryRows);

        if ($stats['matchableBreakdown'] !== []) {
            $matchedRows = [];
            foreach ($stats['matchableBreakdown'] as $code => $info) {
                $matchedRows[] = [
                    $code,
                    $info['name'],
                    $info['cutOff'] !== null ? "{$info['cutOff']} ng/mL" : 'Not configured (NULL)',
                    (string) $info['count'],
                ];
            }

            $this->newLine();
            $this->info($dryRun ? 'Matched drug codes to be populated:' : 'Drug codes populated:');
            $this->table(['Code', 'Drug Name', 'Cut-Off', 'Record Count'], $matchedRows);
        }

        if ($stats['unmatchedCodes'] !== []) {
            $unmatchedRows = [];
            foreach ($stats['unmatchedCodes'] as $code => $count) {
                $unmatchedRows[] = [$code, (string) $count];
            }

            $this->newLine();
            $this->warn('Unmatched substance codes preserved with DrugName = NULL and CutOff = NULL:');
            $this->table(['Substance Code', 'Record Count'], $unmatchedRows);
        }

        return self::SUCCESS;
    }
}
