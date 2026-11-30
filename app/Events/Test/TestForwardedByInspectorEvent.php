<?php

namespace App\Events\Test;

use App\Models\PatientHeader;
use App\Models\PatientTestAction;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TestForwardedByInspectorEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PatientHeader $patientHeader,
        public User $actor,
        public PatientTestAction $action
    ) {
    }
}
