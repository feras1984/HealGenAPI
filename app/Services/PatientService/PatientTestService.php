<?php

namespace App\Services\PatientService;

use App\Models\PatientTest;
use Carbon\Carbon;

class PatientTestService
{
    public function mapTestModel(PatientTest $test): array
    {
        $drug = null;
        if ($test->relationLoaded('drug')) {
            $drug = $test->drug;
        } elseif ($test->DrugId !== null) {
            $drug = $test->drug()->first();
        }

        return [
            'id' => $test->Id,
            'patientHeaderId' => $test->PatientHeaderId,
            'substance' => $test->Substance,
            'drugId' => $test->DrugId !== null ? (int) $test->DrugId : null,
            'drugCode' => $drug?->code ?? $test->Substance,
            'drugName' => $drug?->name,
            'cutOff' => $drug !== null ? (int) $drug->cut_off : null,
            'softwareResult' => $test->SoftwareResult,
            'visualResult' => $test->VisualResult,
            'createdAt' => $test->CreatedAt ? Carbon::make($test->CreatedAt)->format('M d, Y') : null,
        ];
    }
}
