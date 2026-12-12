<?php

namespace App\Console\Commands;

use App\Services\PatientService\PatientTestDrugBackfillService;
use Illuminate\Console\Command;
use RuntimeException;

class BackfillPatientTestDrugIdsCommand extends Command
{
    protected $signature = 'patient-tests:backfill-drug-ids
        {--dry-run : Preview mapping counts and unmatched drug codes without modifying any records}';

    protected $description = 'Idempotently backfill PatientTests.DrugId from the drugs master table using PatientTests.Substance.';

    public function handle(PatientTestDrugBackfillService $backfillService): int
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            $stats = $backfillService->backfill($dryRun);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('DRY RUN MODE — No PatientTests records were modified.');
        }

        $this->info('PatientTests DrugId backfill summary:');
        $this->table(
            ['Metric', 'Count'],
            [
                ['Mode', $dryRun ? 'Dry Run (Preview)' : 'Live Execution'],
                ['Total PatientTests Records', (string) $stats['totalRecords']],
                ['Already Mapped Before Run', (string) $stats['alreadyMapped']],
                [$dryRun ? 'Mappable Records (To Update)' : 'Newly Mapped Records', (string) $stats['newlyMapped']],
                ['Total Mapped After Run', (string) $stats['totalMapped']],
                ['Unmatched Records (Left NULL)', (string) $stats['unmatchedCount']],
                ['NULL / Empty Substance Records', (string) $stats['nullOrEmptyCount']],
            ]
        );

        if ($stats['unmatchedCodes'] !== []) {
            $rows = [];
            foreach ($stats['unmatchedCodes'] as $code => $count) {
                $rows[] = [$code, (string) $count];
            }

            $this->newLine();
            $this->warn('Unmatched drug codes preserved with DrugId = NULL:');
            $this->table(['Substance Code', 'Record Count'], $rows);
        }

        return self::SUCCESS;
    }
}
