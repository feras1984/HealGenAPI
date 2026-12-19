<?php

namespace App\Services\DrugService;

use App\Exceptions\DrugConfigurationIntegrityException;
use App\Exceptions\UnknownDrugCodeException;
use App\Facades\SystemAuditLogService\SystemAuditLogService;
use App\Models\Drug;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DrugConfigurationService
{
    public function normalizeCode(string $code): string
    {
        return Drug::normalizeCode($code);
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     code: string,
     *     cutOff: ?int,
     *     createdAt: ?string,
     *     updatedAt: ?string
     * }
     */
    public function mapDrugModel(Drug $drug): array
    {
        return [
            'id' => (int) $drug->id,
            'name' => (string) $drug->name,
            'code' => (string) $drug->code,
            'cutOff' => $drug->cut_off !== null ? (int) $drug->cut_off : null,
            'createdAt' => $drug->created_at ? Carbon::make($drug->created_at)?->format('M d, Y H:i') : null,
            'updatedAt' => $drug->updated_at ? Carbon::make($drug->updated_at)?->format('M d, Y H:i') : null,
        ];
    }

    /**
     * Return all configured drugs ordered by code then name.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAll(): array
    {
        return Drug::query()
            ->orderBy('code')
            ->orderBy('name')
            ->get()
            ->map(fn (Drug $drug): array => $this->mapDrugModel($drug))
            ->values()
            ->all();
    }

    /**
     * Check whether a normalized drug code is available (case-insensitive, trimmed).
     */
    public function isCodeAvailable(string $code, ?int $ignoreId = null): bool
    {
        $normalized = $this->normalizeCode($code);
        if ($normalized === '') {
            return false;
        }

        $query = DB::table('drugs')
            ->whereRaw($this->normalizedCodeSqlExpression() . ' = ?', [$normalized]);

        if ($ignoreId !== null && $ignoreId > 0) {
            $query->where('id', '!=', $ignoreId);
        }

        return !$query->exists();
    }

    /**
     * Create a new drug configuration record.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data, ?User $actor = null): Drug
    {
        $drug = Drug::create([
            'name' => trim((string) $data['name']),
            'code' => $this->normalizeCode((string) $data['code']),
            'cut_off' => array_key_exists('cut_off', $data) && $data['cut_off'] !== null
                ? (int) $data['cut_off']
                : null,
        ]);

        $this->recordAuditLog(
            $actor,
            'DRUG_CREATED',
            (string) $drug->id,
            [
                'code' => $drug->code,
                'name' => $drug->name,
                'cut_off' => $drug->cut_off,
            ]
        );

        return $drug;
    }

    /**
     * Update an existing drug configuration record.
     * Strictly updates dbo.drugs only and NEVER modifies historical PatientTests snapshots.
     *
     * @param array<string, mixed> $data
     */
    public function update(Drug $drug, array $data, ?User $actor = null): Drug
    {
        $before = [
            'code' => $drug->code,
            'name' => $drug->name,
            'cut_off' => $drug->cut_off,
        ];

        $drug->fill([
            'name' => trim((string) $data['name']),
            'code' => $this->normalizeCode((string) $data['code']),
            'cut_off' => array_key_exists('cut_off', $data) && $data['cut_off'] !== null
                ? (int) $data['cut_off']
                : null,
        ]);
        $drug->save();

        $this->recordAuditLog(
            $actor,
            'DRUG_UPDATED',
            (string) $drug->id,
            [
                'before' => $before,
                'after' => [
                    'code' => $drug->code,
                    'name' => $drug->name,
                    'cut_off' => $drug->cut_off,
                ],
            ]
        );

        return $drug;
    }

    /**
     * Delete a drug configuration record from dbo.drugs only.
     * Historical PatientTests snapshots remain completely intact.
     */
    public function delete(Drug $drug, ?User $actor = null): void
    {
        $snapshot = [
            'id' => (int) $drug->id,
            'code' => $drug->code,
            'name' => $drug->name,
            'cut_off' => $drug->cut_off,
        ];

        $drug->delete();

        $this->recordAuditLog(
            $actor,
            'DRUG_DELETED',
            (string) $snapshot['id'],
            $snapshot
        );
    }

    /**
     * Centralized drug-code resolution for device file ingestion (Excel and direct PDF).
     *
     * @param array<int, string> $rawCodes
     * @return array<string, array{code: string, name: string, cut_off: ?int}>
     *
     * @throws DrugConfigurationIntegrityException
     * @throws UnknownDrugCodeException
     */
    public function resolveSnapshotsForCodes(array $rawCodes): array
    {
        $requestedCodes = [];
        $hasEmptyCode = false;

        foreach ($rawCodes as $rawCode) {
            $normalized = $this->normalizeCode((string) $rawCode);
            if ($normalized === '') {
                $hasEmptyCode = true;
                continue;
            }
            $requestedCodes[$normalized] = $normalized;
        }

        if ($hasEmptyCode) {
            throw new UnknownDrugCodeException(['<EMPTY>']);
        }

        if ($requestedCodes === []) {
            return [];
        }

        $codesList = array_values($requestedCodes);
        $placeholders = implode(', ', array_fill(0, count($codesList), '?'));
        $expr = $this->normalizedCodeSqlExpression();

        $rows = DB::table('drugs')
            ->select(['id', 'name', 'code', 'cut_off'])
            ->whereRaw("{$expr} IN ({$placeholders})", $codesList)
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $normalized = $this->normalizeCode((string) ($row->code ?? ''));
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

        $unknownCodes = [];
        foreach ($codesList as $code) {
            if (!isset($grouped[$code])) {
                $unknownCodes[] = $code;
            }
        }

        if ($unknownCodes !== []) {
            sort($unknownCodes);
            throw new UnknownDrugCodeException($unknownCodes);
        }

        $snapshots = [];
        foreach ($codesList as $code) {
            $matched = $grouped[$code][0];
            $snapshots[$code] = [
                'code' => (string) $matched->code,
                'name' => (string) $matched->name,
                'cut_off' => $matched->cut_off !== null ? (int) $matched->cut_off : null,
            ];
        }

        return $snapshots;
    }

    private function normalizedCodeSqlExpression(): string
    {
        return DB::getDriverName() === 'sqlsrv'
            ? 'UPPER(LTRIM(RTRIM([code])))'
            : 'UPPER(TRIM(code))';
    }

    /**
     * @param array<string, mixed> $details
     */
    private function recordAuditLog(?User $actor, string $action, string $entityId, array $details): void
    {
        try {
            if (!Schema::hasTable('system_audit_logs')) {
                return;
            }

            SystemAuditLogService::logAction(
                $actor,
                $action,
                'Drug',
                $entityId,
                $details
            );
        } catch (Throwable) {
            // Do not fail configuration writes if audit logging is unavailable
        }
    }
}
