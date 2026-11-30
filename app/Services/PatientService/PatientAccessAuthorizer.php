<?php

namespace App\Services\PatientService;

use App\Models\Device;
use App\Models\DeviceUser;
use App\Models\PatientHeader;
use App\Models\User;

class PatientAccessAuthorizer
{
    public const AUTHORIZED_ROLES = ['administrator', 'expert', 'inspector', 'employee'];

    /**
     * Resolve the normalized lowercase HealGen role for a user.
     */
    public function resolveRole(?User $user): string
    {
        if (!$user) {
            return '';
        }

        $adminRef = $user->relationLoaded('reference')
            ? $user->reference
            : $user->reference()->first();

        return strtolower($adminRef && isset($adminRef->role) ? trim((string) $adminRef->role) : '');
    }

    /**
     * Enforce view or attachment-write authorization on a PatientHeader record.
     * Preserves exact HealGen role, location, and device authorization rules.
     */
    public function authorize(?User $user, PatientHeader $patient, bool $writeAccess = false): void
    {
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if ($user->is_active === false) {
            abort(403, 'Unauthorized. Your account is inactive.');
        }

        $role = $this->resolveRole($user);

        if (!in_array($role, self::AUTHORIZED_ROLES, true)) {
            abort(403, 'Unauthorized role. You do not have permission to access test records.');
        }

        if ($writeAccess && $role !== 'employee') {
            abort(403, 'Unauthorized. Only users with the Employee role can upload or delete test attachments.');
        }

        if ($role === 'administrator' || $role === 'expert') {
            return;
        }

        if ($role === 'inspector') {
            $assignedLocationId = $user->getAssignedLocationId();
            if (!$assignedLocationId) {
                abort(403, 'You are not currently assigned to an active location.');
            }

            $patientLocationId = $this->resolvePatientLocationId($patient);
            if (!$patientLocationId || (int) $patientLocationId !== (int) $assignedLocationId) {
                abort(403, 'Unauthorized access to test record outside your assigned location.');
            }

            return;
        }

        if ($role === 'employee') {
            if (!$this->isEmployeeAssignedToPatientDevice($user, $patient)) {
                $hasAnyDevice = DeviceUser::query()
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->exists();

                if (!$hasAnyDevice) {
                    abort(403, 'You are not currently assigned to any active device.');
                }

                abort(403, 'Unauthorized access to test record. This test did not originate from your assigned devices.');
            }

            return;
        }

        abort(403, 'Unauthorized access to test record.');
    }

    /**
     * Non-throwing check whether the user can inspect (Forward/Retest) a given test.
     * Mirrors InspectorService::verifyInspectorTestAuthorization().
     */
    public function canInspectTest(?User $user, PatientHeader $patient): bool
    {
        if (!$user || $user->is_active === false) {
            return false;
        }

        $role = $this->resolveRole($user);
        if (!in_array($role, ['inspector', 'administrator'], true)) {
            return false;
        }

        $patientLocationId = $this->resolvePatientLocationId($patient);
        if (!$patientLocationId) {
            return false;
        }

        if ($role === 'inspector') {
            $assignedLocationId = $user->getAssignedLocationId();
            if ($assignedLocationId === null) {
                return false;
            }

            return (int) $patientLocationId === (int) $assignedLocationId;
        }

        return true;
    }

    /**
     * Non-throwing check whether the user can upload/replace/delete test attachments.
     */
    public function canWriteAttachment(?User $user, PatientHeader $patient): bool
    {
        if (!$user || $user->is_active === false) {
            return false;
        }

        if ($this->resolveRole($user) !== 'employee') {
            return false;
        }

        if (!$patient->canEmployeeManageAttachment()) {
            return false;
        }

        return $this->isEmployeeAssignedToPatientDevice($user, $patient);
    }

    public function resolvePatientLocationId(PatientHeader $patient): ?int
    {
        $patientDeviceId = $patient->DeviceId ?? $patient->device_id;
        $patientLocationId = $patient->device?->location_id
            ?? ($patientDeviceId ? Device::where('id', $patientDeviceId)->value('location_id') : null)
            ?? ($patient->DeviceCode ? Device::where('device_code', $patient->DeviceCode)->value('location_id') : null);

        return $patientLocationId ? (int) $patientLocationId : null;
    }

    protected function isEmployeeAssignedToPatientDevice(User $user, PatientHeader $patient): bool
    {
        $assignedDeviceUsers = DeviceUser::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->with('device')
            ->get();

        if ($assignedDeviceUsers->isEmpty()) {
            return false;
        }

        $assignedDeviceIds = $assignedDeviceUsers->pluck('device_id')->map(fn ($id) => (int) $id)->all();
        $assignedDeviceCodes = $assignedDeviceUsers->pluck('device.device_code')->filter()->all();

        $patientDeviceId = $patient->DeviceId ?? $patient->device_id;
        if (!$patientDeviceId && ($patient->DeviceCode ?? $patient->device_code)) {
            $patientDeviceId = Device::where('device_code', $patient->DeviceCode ?? $patient->device_code)->value('id');
        }

        $patientDeviceCode = $patient->DeviceCode ?? $patient->device_code;
        if (!$patientDeviceCode && $patientDeviceId) {
            $patientDeviceCode = Device::where('id', $patientDeviceId)->value('device_code');
        }

        if ($patientDeviceId && in_array((int) $patientDeviceId, $assignedDeviceIds, true)) {
            return true;
        }

        if ($patientDeviceCode && in_array($patientDeviceCode, $assignedDeviceCodes, true)) {
            return true;
        }

        return false;
    }
}
