<?php

namespace App\Events\Test;

use App\Models\File;
use App\Models\PatientHeader;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TestFileUploadedEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PatientHeader $patientHeader,
        public User $actor,
        public File $file
    ) {
    }
}
