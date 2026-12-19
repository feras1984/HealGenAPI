<?php

namespace App\Services\PatientService;

use App\Exceptions\DrugConfigurationIntegrityException;
use App\Facades\SystemAuditLogService\SystemAuditLogService;
use App\Models\Drug;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class PatientTestDrugSnapshotBackfillService
{
    /**
     * Read-only analysis of PatientTests rows where DrugName IS NULL against dbo.drugs.
     *
     * @return array{
     *     totalRecords: int,
     *     alreadyPopulated: int,
     *     pendingInScope: int,
     *     matchablePending: int,
     *     unmatchedPending: int,
     *     nullOrEmptyPending: int,
     *     matchableBreakdown: array<string, array{count: int, name: string, cutOff: ?int}>,
     *     unmatchedBreakdown: array<string, int>,
     *     before: ?string,
     *     maxId: ?int
     * }
     */
    public function analyze(?string $before = null, ?int $maxId = null): array
    {
        $this->ensureRequiredSchema();
        $beforeCarbon = $this->parseBefore($before);
        $this->validateMaxId($maxId);

        $drugMap = $this->loadValidatedDrugMap();

        $totalRecords = (int) DB::table('PatientTests')->count();
        $alreadyPopulated = (int) DB::table('PatientTests')->whereNotNull('DrugName')->count();

        $pendingQuery = DB::table('PatientTests')->whereNull('DrugName');
        $this->applyOptionalFilters($pendingQuery, $beforeCarbon, $maxId);

        $pendingGroups = $pendingQuery
            ->select('Substance', DB::raw('COUNT(*) as row_count'))
            ->groupBy('Substance')
            ->get();

        $pendingInScope = 0;
        $matchablePending = 0;
        $unmatchedPending = 0;
        $nullOrEmptyPending = 0;
        $matchableBreakdown = [];
        $unmatchedBreakdown = [];

        foreach ($pendingGroups as $group) {
            $count = (int) $group->row_count;
            $pendingInScope += $count;
            $rawSubstance = $group->Substance;

            if ($rawSubstance === null) {
                $nullOrEmptyPending += $count;
                $unmatchedPending += $count;
                $unmatchedBreakdown['<NULL>'] = ($unmatchedBreakdown['<NULL>'] ?? 0) + $count;
                continue;
            }

            $normalized = Drug::normalizeCode((string) $rawSubstance);
            if ($normalized === '') {
                $nullOrEmptyPending += $count;
                $unmatchedPending += $count;
                $unmatchedBreakdown['<EMPTY>'] = ($unmatchedBreakdown['<EMPTY>'] ?? 0) + $count;
                continue;
            }

            if (isset($drugMap[$normalized])) {
                $matchablePending += $count;
                if (!isset($matchableBreakdown[$normalized])) {
                    $matchableBreakdown[$normalized] = [
                        'count' => 0,
                        'name' => $drugMap[$normalized]['name'],
                        'cutOff' => $drugMap[$normalized]['cut_off'],
                    ];
                }
                $matchableBreakdown[$normalized]['count'] += $count;
            } else {
                $unmatchedPending += $count;
                $unmatchedBreakdown[$normalized] = ($unmatchedBreakdown[$normalized] ?? 0) + $count;
            }
        }

        ksort($matchableBreakdown);
        arsort($unmatchedBreakdown);

        return [
            'totalRecords' => $totalRecords,
            'alreadyPopulated' => $alreadyPopulated,
            'pendingInScope' => $pendingInScope,
            'matchablePending' => $matchablePending,
            'unmatchedPending' => $unmatchedPending,
            'nullOrEmptyPending' => $nullOrEmptyPending,
            'matchableBreakdown' => $matchableBreakdown,
            'unmatchedBreakdown' => $unmatchedBreakdown,
            'before' => $beforeCarbon?->format('Y-m-d H:i:s'),
            'maxId' => $maxId,
        ];
    }

    /**
     * Idempotently backfill PatientTests.DrugName and PatientTests.CutOff for legacy rows
     * where DrugName IS NULL and Substance matches dbo.drugs.code.
     *
     * Strictly preserves:
     * - Existing rows that already have DrugName populated (including legitimate NULL CutOff snapshots).
     * - Unmatched / NULL / empty Substance rows (left NULL and reported).
     * - Substance, SoftwareResult, VisualResult, CreatedAt, and UpdatedAt columns.
     *
     * @return array{
     *     dryRun: bool,
     *     totalRecords: int,
     *     alreadyPopulated: int,
     *     pendingInScope: int,
     *     newlyUpdated: int,
     *     totalPopulated: int,
     *     unmatchedCount: int,
     *     nullOrEmptyCount: int,
     *     matchableBreakdown: array<string, array{count: int, name: string, cutOff: ?int}>,
     *     unmatchedCodes: array<string, int>,
     *     before: ?string,
     *     maxId: ?int
     * }
     */
    public function backfill(bool $dryRun = true, ?string $before = null, ?int $maxId = null): array
    {
        $beforeAnalysis = $this->analyze($before, $maxId);

        if ($dryRun) {
            return [
                'dryRun' => true,
                'totalRecords' => $beforeAnalysis['totalRecords'],
                'alreadyPopulated' => $beforeAnalysis['alreadyPopulated'],
                'pendingInScope' => $beforeAnalysis['pendingInScope'],
                'newlyUpdated' => $beforeAnalysis['matchablePending'],
                'totalPopulated' => $beforeAnalysis['alreadyPopulated'] + $beforeAnalysis['matchablePending'],
                'unmatchedCount' => $beforeAnalysis['unmatchedPending'],
                'nullOrEmptyCount' => $beforeAnalysis['nullOrEmptyPending'],
                'matchableBreakdown' => $beforeAnalysis['matchableBreakdown'],
                'unmatchedCodes' => $beforeAnalysis['unmatchedBreakdown'],
                'before' => $beforeAnalysis['before'],
                'maxId' => $beforeAnalysis['maxId'],
            ];
        }

        $beforeCarbon = $this->parseBefore($before);
        $drugMap = $this->loadValidatedDrugMap();
        $normalizedColumnExpr = $this->normalizedSubstanceSqlExpression();

        $newlyUpdated = DB::transaction(function () use (
            $beforeAnalysis,
            $drugMap,
            $normalizedColumnExpr,
            $beforeCarbon,
            $maxId
        ): int {
            $updatedTotal = 0;

            foreach (array_keys($beforeAnalysis['matchableBreakdown']) as $normalizedCode) {
                $snapshot = $drugMap[$normalizedCode];

                $updateQuery = DB::table('PatientTests')
                    ->whereNull('DrugName')
                    ->whereNotNull('Substance')
                    ->whereRaw("{$normalizedColumnExpr} = ?", [$normalizedCode]);

                $this->applyOptionalFilters($updateQuery, $beforeCarbon, $maxId);

                $affected = $updateQuery->update([
                    'DrugName' => $snapshot['name'],
                    'CutOff' => $snapshot['cut_off'],
                ]);

                $updatedTotal += $affected;
            }

            return $updatedTotal;
        });

        $afterAnalysis = $this->analyze($before, $maxId);

        $this->recordAuditLog([
            'newly_updated' => $newlyUpdated,
            'already_populated_before' => $beforeAnalysis['alreadyPopulated'],
            'total_populated_after' => $afterAnalysis['alreadyPopulated'],
            'unmatched_count' => $afterAnalysis['unmatchedPending'],
            'before' => $beforeAnalysis['before'],
            'max_id' => $beforeAnalysis['maxId'],
        ]);

        return [
            'dryRun' => false,
            'totalRecords' => $afterAnalysis['totalRecords'],
            'alreadyPopulated' => $beforeAnalysis['alreadyPopulated'],
            'pendingInScope' => $beforeAnalysis['pendingInScope'],
            'newlyUpdated' => $newlyUpdated,
            'totalPopulated' => $afterAnalysis['alreadyPopulated'],
            'unmatchedCount' => $afterAnalysis['unmatchedPending'],
            'nullOrEmptyCount' => $afterAnalysis['nullOrEmptyPending'],
            'matchableBreakdown' => $beforeAnalysis['matchableBreakdown'],
            'unmatchedCodes' => $afterAnalysis['unmatchedBreakdown'],
            'before' => $beforeAnalysis['before'],
            'maxId' => $beforeAnalysis['maxId'],
        ];
    }

    /**
     * Load all configured drugs, normalizing codes and rejecting empty or ambiguous catalogs.
     *
     * @return array<string, array{code: string, name: string, cut_off: ?int}>
     */
    private function loadValidatedDrugMap(): array
    {
        $rows = DB::table('drugs')->get(['id', 'name', 'code', 'cut_off']);

        if ($rows->isEmpty()) {
            throw new RuntimeException(
                'Cannot backfill PatientTests drug snapshots: the drugs table is empty. Configure drugs first.'
            );
        }

        $grouped = [];
        foreach ($rows as $row) {
            $normalized = Drug::normalizeCode((string) ($row->code ?? ''));
            if ($normalized === '') {
                continue;
            }
            $grouped[$normalized][] = $row;
        }

        $duplicateCodes = [];
        foreach ($grouped as $code => $matches) {
            if (count($matches) > 1) {
                $duplicateCodes[] = $code;
            }
        }

        if ($duplicateCodes !== []) {
            sort($duplicateCodes);
            throw new DrugConfigurationIntegrityException($duplicateCodes);
        }

        $map = [];
        foreach ($grouped as $code => $matches) {
            $row = $matches[0];
            $map[$code] = [
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'cut_off' => $row->cut_off !== null ? (int) $row->cut_off : null,
            ];
        }

        return $map;
    }

    private function applyOptionalFilters(Builder $query, ?Carbon $beforeCarbon, ?int $maxId): void
    {
        if ($beforeCarbon !== null) {
            $query->where('CreatedAt', '<', $beforeCarbon->format('Y-m-d H:i:s'));
        }

        if ($maxId !== null) {
            $query->where('Id', '<=', $maxId);
        }
    }

    private function parseBefore(?string $before): ?Carbon
    {
        if ($before === null || trim($before) === '') {
            return null;
        }

        try {
            return Carbon::parse(trim($before));
        } catch (Throwable) {
            throw new InvalidArgumentException("Invalid --before datetime value: '{$before}'.");
        }
    }

    private function validateMaxId(?int $maxId): void
    {
        if ($maxId !== null && $maxId <= 0) {
            throw new InvalidArgumentException('The --max-id option must be a positive integer.');
        }
    }

    private function normalizedSubstanceSqlExpression(): string
    {
        return DB::getDriverName() === 'sqlsrv'
            ? 'UPPER(LTRIM(RTRIM([Substance])))'
            : 'UPPER(TRIM(Substance))';
    }

    private function ensureRequiredSchema(): void
    {
        if (!Schema::hasTable('drugs')) {
            throw new RuntimeException('Cannot backfill PatientTests drug snapshots: the drugs table does not exist.');
        }

        if (!Schema::hasTable('PatientTests')) {
            throw new RuntimeException('Cannot backfill PatientTests drug snapshots: the PatientTests table does not exist.');
        }

        foreach (['Substance', 'DrugName', 'CutOff'] as $column) {
            if (!Schema::hasColumn('PatientTests', $column)) {
                throw new RuntimeException(
                    "Cannot backfill PatientTests drug snapshots: PatientTests.{$column} column does not exist."
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $details
     */
    private function recordAuditLog(array $details): void
    {
        try {
            if (!Schema::hasTable('system_audit_logs')) {
                return;
            }

            SystemAuditLogService::logAction(
                null,
                'PATIENT_TESTS_DRUG_SNAPSHOTS_BACKFILLED',
                'PatientTests',
                'bulk',
                $details
            );
        } catch (Throwable) {
            // Do not fail CLI backfill if audit logging is unavailable
        }
    }
}
