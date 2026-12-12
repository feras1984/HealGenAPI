<?php

namespace App\Services\PatientService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PatientTestDrugBackfillService
{
    /**
     * Read-only analysis of PatientTests rows against the drugs master table.
     *
     * @return array{
     *     totalRecords: int,
     *     alreadyMapped: int,
     *     pendingRecords: int,
     *     mappablePending: int,
     *     unmatchedPending: int,
     *     nullOrEmptyPending: int,
     *     mappableBreakdown: array<string, int>,
     *     unmatchedBreakdown: array<string, int>
     * }
     */
    public function analyze(): array
    {
        $this->ensureRequiredSchema();

        $totalRecords = (int) DB::table('PatientTests')->count();
        $alreadyMapped = (int) DB::table('PatientTests')->whereNotNull('DrugId')->count();
        $pendingRecords = $totalRecords - $alreadyMapped;

        $drugMap = $this->loadDrugCodeMap();

        $pendingGroups = DB::table('PatientTests')
            ->whereNull('DrugId')
            ->select('Substance', DB::raw('COUNT(*) as row_count'))
            ->groupBy('Substance')
            ->get();

        $mappablePending = 0;
        $unmatchedPending = 0;
        $nullOrEmptyPending = 0;
        $mappableBreakdown = [];
        $unmatchedBreakdown = [];

        foreach ($pendingGroups as $group) {
            $count = (int) $group->row_count;
            $rawSubstance = $group->Substance;

            if ($rawSubstance === null) {
                $nullOrEmptyPending += $count;
                $unmatchedPending += $count;
                $unmatchedBreakdown['<NULL>'] = ($unmatchedBreakdown['<NULL>'] ?? 0) + $count;
                continue;
            }

            $normalized = strtoupper(trim((string) $rawSubstance));
            if ($normalized === '') {
                $nullOrEmptyPending += $count;
                $unmatchedPending += $count;
                $unmatchedBreakdown['<EMPTY>'] = ($unmatchedBreakdown['<EMPTY>'] ?? 0) + $count;
                continue;
            }

            if (isset($drugMap[$normalized])) {
                $mappablePending += $count;
                $mappableBreakdown[$normalized] = ($mappableBreakdown[$normalized] ?? 0) + $count;
            } else {
                $unmatchedPending += $count;
                $unmatchedBreakdown[$normalized] = ($unmatchedBreakdown[$normalized] ?? 0) + $count;
            }
        }

        ksort($mappableBreakdown);
        arsort($unmatchedBreakdown);

        return [
            'totalRecords' => $totalRecords,
            'alreadyMapped' => $alreadyMapped,
            'pendingRecords' => $pendingRecords,
            'mappablePending' => $mappablePending,
            'unmatchedPending' => $unmatchedPending,
            'nullOrEmptyPending' => $nullOrEmptyPending,
            'mappableBreakdown' => $mappableBreakdown,
            'unmatchedBreakdown' => $unmatchedBreakdown,
        ];
    }

    /**
     * Backfill PatientTests.DrugId for rows where DrugId IS NULL and Substance matches drugs.code.
     * Preserves all existing rows and never assigns arbitrary DrugIds to unmatched codes.
     *
     * @return array{
     *     dryRun: bool,
     *     totalRecords: int,
     *     alreadyMapped: int,
     *     newlyMapped: int,
     *     totalMapped: int,
     *     unmatchedCount: int,
     *     nullOrEmptyCount: int,
     *     unmatchedCodes: array<string, int>
     * }
     */
    public function backfill(bool $dryRun = false): array
    {
        $before = $this->analyze();

        if ($dryRun) {
            return [
                'dryRun' => true,
                'totalRecords' => $before['totalRecords'],
                'alreadyMapped' => $before['alreadyMapped'],
                'newlyMapped' => $before['mappablePending'],
                'totalMapped' => $before['alreadyMapped'] + $before['mappablePending'],
                'unmatchedCount' => $before['unmatchedPending'],
                'nullOrEmptyCount' => $before['nullOrEmptyPending'],
                'unmatchedCodes' => $before['unmatchedBreakdown'],
            ];
        }

        $drugMap = $this->loadDrugCodeMap();
        $driver = DB::getDriverName();
        $normalizedColumnExpr = $driver === 'sqlsrv'
            ? 'UPPER(LTRIM(RTRIM(Substance)))'
            : 'UPPER(TRIM(Substance))';

        $newlyMapped = DB::transaction(function () use ($drugMap, $normalizedColumnExpr): int {
            $updatedTotal = 0;

            foreach ($drugMap as $normalizedCode => $drugId) {
                $affected = DB::table('PatientTests')
                    ->whereNull('DrugId')
                    ->whereNotNull('Substance')
                    ->whereRaw("{$normalizedColumnExpr} = ?", [$normalizedCode])
                    ->update(['DrugId' => $drugId]);

                $updatedTotal += $affected;
            }

            return $updatedTotal;
        });

        $after = $this->analyze();

        return [
            'dryRun' => false,
            'totalRecords' => $after['totalRecords'],
            'alreadyMapped' => $before['alreadyMapped'],
            'newlyMapped' => $newlyMapped,
            'totalMapped' => $after['alreadyMapped'],
            'unmatchedCount' => $after['unmatchedPending'],
            'nullOrEmptyCount' => $after['nullOrEmptyPending'],
            'unmatchedCodes' => $after['unmatchedBreakdown'],
        ];
    }

    /**
     * @return array<string, int>
     */
    private function loadDrugCodeMap(): array
    {
        $map = [];
        $drugs = DB::table('drugs')->get(['id', 'code']);

        foreach ($drugs as $drug) {
            $normalized = strtoupper(trim((string) $drug->code));
            if ($normalized !== '') {
                $map[$normalized] = (int) $drug->id;
            }
        }

        return $map;
    }

    private function ensureRequiredSchema(): void
    {
        if (!Schema::hasTable('drugs')) {
            throw new RuntimeException('Cannot backfill DrugId: the drugs table does not exist.');
        }

        if (!Schema::hasTable('PatientTests')) {
            throw new RuntimeException('Cannot backfill DrugId: the PatientTests table does not exist.');
        }

        if (!Schema::hasColumn('PatientTests', 'DrugId')) {
            throw new RuntimeException('Cannot backfill DrugId: PatientTests.DrugId column does not exist.');
        }
    }
}
