<?php

namespace App\Services\PatientService;

use App\Models\PatientTest;
use Carbon\Carbon;

class PatientTestService
{
    public function mapTestModel(PatientTest $test): array
    {
        return [
            'id' => $test->Id,
            'patientHeaderId' => $test->PatientHeaderId,
            'substance' => $test->Substance,
            'drugCode' => $test->Substance,
            'drugName' => $test->DrugName,
            'cutOff' => $test->CutOff !== null ? (int) $test->CutOff : null,
            'softwareResult' => $test->SoftwareResult,
            'visualResult' => $test->VisualResult,
            'createdAt' => $test->CreatedAt ? Carbon::make($test->CreatedAt)->format('M d, Y') : null,
        ];
    }
}
