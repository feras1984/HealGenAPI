<?php

namespace App\Events\Test;

use App\Models\PatientHeader;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TestImportedEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PatientHeader $patientHeader
    ) {
    }
}
