<?php

namespace App\Services\NotificationService;

use App\Models\Admin;
use App\Models\Device;
use App\Models\DeviceUser;
use App\Models\LocationInspector;
use App\Models\PatientHeader;
use App\Models\User;
use App\Services\InspectorService\InspectorService;
use App\Services\SupervisorService\SupervisorService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RecipientResolver
{
    /**
     * Resolve recipients for a newly imported test.
     * - Status 'Imported': active location-assigned Inspectors + active Experts (Direct Expert Review).
     * - Status 'Blocked': active Administrators.
     *
     * @return Collection<int, User>
     */
    public function resolveForTestImported(PatientHeader $patientHeader): Collection
    {
        if ($patientHeader->Status === 'Blocked') {
            return $this->activeUsersByRoles(['administrator']);
        }

        if (!in_array($patientHeader->Status, InspectorService::PENDING_STATUSES, true)) {
            return collect();
        }

        $locationId = $this->resolveLocationId($patientHeader);
        $inspectors = $this->activeInspectorsForLocation($locationId);
        $experts = $this->activeUsersByRoles(['expert']);

        return $inspectors
            ->concat($experts)
            ->unique('id')
            ->values();
    }

    /**
     * Resolve recipients when an Inspector forwards a test (INSPECTOR_ACCEPT).
     * Active Experts (excluding the actor).
     *
     * @return Collection<int, User>
     */
    public function resolveForInspectorForwarded(PatientHeader $patientHeader, ?User $actor = null): Collection
    {
        return $this->activeUsersByRoles(['expert'], $actor);
    }

    /**
     * Resolve recipients when an Inspector requests a retest (INSPECTOR_REJECT).
     * Active Employees currently assigned to the test's device (excluding the actor).
     *
     * @return Collection<int, User>
     */
    public function resolveForInspectorRetest(PatientHeader $patientHeader, ?User $actor = null): Collection
    {
        $deviceId = $this->resolveDeviceId($patientHeader);

        return $this->activeEmployeesForDevice($deviceId, $actor);
    }

    /**
     * Resolve recipients when an Expert confirms or rejects a test.
     * 1. Active Employees currently assigned to the test's device.
     * 2. The Inspector who previously acted on the test, ONLY if still active
     *    and still actively assigned to the test's location.
     *
     * @return Collection<int, User>
     */
    public function resolveForExpertDecision(PatientHeader $patientHeader, ?User $actor = null): Collection
    {
        $deviceId = $this->resolveDeviceId($patientHeader);
        $recipients = $this->activeEmployeesForDevice($deviceId, $actor);

        $locationId = $this->resolveLocationId($patientHeader);
        if ($locationId !== null) {
            $patientHeader->loadMissing('latestInspectorAction.user.reference');
            $inspectorUser = $patientHeader->latestInspectorAction?->user;

            if (
                $inspectorUser
                && $inspectorUser->is_active
                && $inspectorUser->hasAdminRole('inspector')
                && (!$actor || (int) $inspectorUser->id !== (int) $actor->id)
                && (int) $inspectorUser->getAssignedLocationId() === (int) $locationId
            ) {
                $recipients = $recipients->push($inspectorUser);
            }
        }

        return $recipients->unique('id')->values();
    }

    /**
     * Resolve recipients when an Employee uploads/replaces a test attachment.
     * - Active Inspectors for device location if test is still pending inspection.
     * - Active Experts if test is still pending expert review.
     *
     * @return Collection<int, User>
     */
    public function resolveForTestFileUploaded(PatientHeader $patientHeader, ?User $actor = null): Collection
    {
        $recipients = collect();

        if (in_array($patientHeader->Status, InspectorService::PENDING_STATUSES, true)) {
            $locationId = $this->resolveLocationId($patientHeader);
            $recipients = $recipients->concat($this->activeInspectorsForLocation($locationId, $actor));
        }

        if (in_array($patientHeader->Status, SupervisorService::PENDING_STATUSES, true)) {
            $recipients = $recipients->concat($this->activeUsersByRoles(['expert'], $actor));
        }

        return $recipients->unique('id')->values();
    }

    /**
     * Resolve recipients when HIS dispatch fails permanently (FailedToSend).
     * Active Administrators + confirming Expert (if active).
     *
     * @return Collection<int, User>
     */
    public function resolveForHisDispatchFailed(PatientHeader $patientHeader): Collection
    {
        $recipients = $this->activeUsersByRoles(['administrator']);

        $patientHeader->loadMissing('latestSupervisorAction.user.reference');
        $confirmingUser = $patientHeader->latestSupervisorAction?->user;

        if ($confirmingUser && $confirmingUser->is_active && $confirmingUser->hasAdminRole(['expert', 'administrator'])) {
            $recipients = $recipients->push($confirmingUser);
        }

        return $recipients->unique('id')->values();
    }

    /**
     * Fetch active users matching any of the provided AdminRoleEnum role names (case-insensitive).
     *
     * @param array<int, string> $roles
     * @return Collection<int, User>
     */
    protected function activeUsersByRoles(array $roles, ?User $excludeActor = null): Collection
    {
        $normalized = array_values(array_unique(array_map(
            fn (string $role) => strtolower(trim($role)),
            $roles
        )));

        if (empty($normalized)) {
            return collect();
        }

        $adminIds = Admin::query()
            ->whereIn(DB::raw('LOWER(role)'), $normalized)
            ->pluck('id');

        if ($adminIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->where('is_active', true)
            ->where('reference_type', Admin::class)
            ->whereIn('reference_id', $adminIds)
            ->when($excludeActor, fn ($q) => $q->where('id', '!=', $excludeActor->id))
            ->get();
    }

    /**
     * Fetch active Inspectors currently assigned to the given location ID.
     *
     * @return Collection<int, User>
     */
    protected function activeInspectorsForLocation(?int $locationId, ?User $excludeActor = null): Collection
    {
        if (!$locationId) {
            return collect();
        }

        $inspectorUserIds = LocationInspector::query()
            ->where('location_id', $locationId)
            ->where('is_active', true)
            ->pluck('user_id');

        if ($inspectorUserIds->isEmpty()) {
            return collect();
        }

        $inspectorAdminIds = Admin::query()
            ->whereRaw('LOWER(role) = ?', ['inspector'])
            ->pluck('id');

        if ($inspectorAdminIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $inspectorUserIds)
            ->where('is_active', true)
            ->where('reference_type', Admin::class)
            ->whereIn('reference_id', $inspectorAdminIds)
            ->when($excludeActor, fn ($q) => $q->where('id', '!=', $excludeActor->id))
            ->get();
    }

    /**
     * Fetch active Employees currently assigned to the given device ID.
     *
     * @return Collection<int, User>
     */
    protected function activeEmployeesForDevice(?int $deviceId, ?User $excludeActor = null): Collection
    {
        if (!$deviceId) {
            return collect();
        }

        $employeeUserIds = DeviceUser::query()
            ->where('device_id', $deviceId)
            ->where('is_active', true)
            ->pluck('user_id');

        if ($employeeUserIds->isEmpty()) {
            return collect();
        }

        $employeeAdminIds = Admin::query()
            ->whereRaw('LOWER(role) = ?', ['employee'])
            ->pluck('id');

        if ($employeeAdminIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $employeeUserIds)
            ->where('is_active', true)
            ->where('reference_type', Admin::class)
            ->whereIn('reference_id', $employeeAdminIds)
            ->when($excludeActor, fn ($q) => $q->where('id', '!=', $excludeActor->id))
            ->get();
    }

    protected function resolveDeviceId(PatientHeader $patientHeader): ?int
    {
        $deviceId = $patientHeader->DeviceId ?? $patientHeader->device_id;
        if ($deviceId) {
            return (int) $deviceId;
        }

        $deviceCode = $patientHeader->DeviceCode ?? $patientHeader->device_code;
        if ($deviceCode) {
            $resolved = Device::query()->where('device_code', $deviceCode)->value('id');
            return $resolved ? (int) $resolved : null;
        }

        return null;
    }

    protected function resolveLocationId(PatientHeader $patientHeader): ?int
    {
        $patientHeader->loadMissing('device');
        if ($patientHeader->device?->location_id) {
            return (int) $patientHeader->device->location_id;
        }

        $deviceId = $this->resolveDeviceId($patientHeader);
        if (!$deviceId) {
            return null;
        }

        $locationId = Device::query()->where('id', $deviceId)->value('location_id');

        return $locationId ? (int) $locationId : null;
    }
}
