<?php

namespace App\Services;

use App\Models\PatientHeader;
use App\Models\PatientTest;
use App\Services\PatientService\PatientHeaderService;
use App\Services\PatientService\PatientTestService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PatientService
{
    /**
     * Standard eager-loading relations matching PatientHeaderService to avoid N+1 queries.
     *
     * @var array<int, string>
     */
    private const HEADER_RELATIONS = [
        'device.location',
        'device.deviceType',
        'tests.drug',
        'file',
        'latestInspectorAction.user.reference',
        'latestSupervisorAction.user.reference',
        'actions.user.reference',
    ];

    private PatientHeaderService $patientHeaderService;
    private PatientTestService $patientTestService;

    public function __construct(
        ?PatientHeaderService $patientHeaderService = null,
        ?PatientTestService $patientTestService = null
    ) {
        $this->patientHeaderService = $patientHeaderService ?? new PatientHeaderService();
        $this->patientTestService = $patientTestService ?? new PatientTestService();
    }

    public function getPendingPatients(array $filters, int $perPage = 50): LengthAwarePaginator
    {
        $query = DB::table('PatientHeader')
            ->where(function ($query) {
                $query->where('Status', 'Imported')
                    ->orWhere('Status', 'FailedToSend');
            });

        if (!empty($filters['patient_id'])) {
            $query->where('PatientId', $filters['patient_id']);
        }

        if (!empty($filters['donor_id'])) {
            $query->where('DonorId', $filters['donor_id']);
        }

        if (!empty($filters['from_date'])) {
            $query->whereDate('CreatedAt', '>=', $filters['from_date']);
        }

        if (!empty($filters['to_date'])) {
            $query->whereDate('CreatedAt', '<=', $filters['to_date']);
        }

        return $query
            ->orderBy('Id')
            ->paginate($perPage);

        /*
         * Mapped PatientHeaderService return value (commented to preserve legacy DB response):
         *
         * $query = PatientHeader::query()
         *     ->with(self::HEADER_RELATIONS)
         *     ->where(function ($query) {
         *         $query->where('Status', 'Imported')
         *             ->orWhere('Status', 'FailedToSend');
         *     });
         *
         * if (!empty($filters['patient_id'])) {
         *     $query->where('PatientId', $filters['patient_id']);
         * }
         *
         * if (!empty($filters['donor_id'])) {
         *     $query->where('DonorId', $filters['donor_id']);
         * }
         *
         * if (!empty($filters['from_date'])) {
         *     $query->whereDate('CreatedAt', '>=', $filters['from_date']);
         * }
         *
         * if (!empty($filters['to_date'])) {
         *     $query->whereDate('CreatedAt', '<=', $filters['to_date']);
         * }
         *
         * return $query
         *     ->orderBy('Id')
         *     ->paginate($perPage)
         *     ->through(fn (PatientHeader $patient): array => $this->patientHeaderService->mapPatientModel($patient));
         */
    }

    public function getPatientById(int $id): ?object
    {
        return DB::table('PatientHeader')
            ->where('Id', $id)
            ->first();

        /*
         * Mapped PatientHeaderService return value (commented to preserve legacy DB response):
         *
         * $patient = PatientHeader::query()
         *     ->with(self::HEADER_RELATIONS)
         *     ->find($id);
         *
         * if (!$patient) {
         *     return null;
         * }
         *
         * return $this->patientHeaderService->mapPatientModel($patient);
         */
    }

    public function getPatientTests(int $patientHeaderId): Collection
    {
        return PatientTest::query()
            ->with('drug')
            ->where('PatientHeaderId', $patientHeaderId)
            ->orderBy('Id')
            ->get()
            ->map(fn (PatientTest $test): array => $this->patientTestService->mapTestModel($test));
    }

    public function markAsSentToHIS(int $id, ?string $reference = null): bool
    {
        return DB::table('PatientHeader')
            ->where('Id', $id)
            ->update([
                'Status' => 'SentToHIS',
                'UpdatedAt' => now(),
            ]) > 0;
    }

    public function markAsFailedToSend(int $id): bool
    {
        return DB::table('PatientHeader')
            ->where('Id', $id)
            ->update([
                'Status' => 'FailedToSend',
                'UpdatedAt' => now(),
            ]) > 0;
    }

    public function getPatientForHIS(int $id): ?array
    {
        $patient = $this->getPatientById($id);

        if (!$patient) {
            return null;
        }

        return [
            'patient' => (array) $patient,
            'tests' => $this->getPatientTests($id),
        ];
    }

    public function exists(int $id): bool
    {
        return DB::table('PatientHeader')
            ->where('Id', $id)
            ->exists();
    }
}
