<?php

namespace App\Listeners;

use App\Events\Test\TestFileUploadedEvent;
use App\Services\NotificationService\NotificationDispatcher;
use Illuminate\Support\Facades\Log;

class SendTestFileUploadedNotification
{
    public function __construct(
        protected NotificationDispatcher $dispatcher
    ) {
    }

    public function handle(TestFileUploadedEvent $event): void
    {
        try {
            $this->dispatcher->dispatchTestFileUploaded($event);
        } catch (\Throwable $e) {
            Log::error('SendTestFileUploadedNotification failed: ' . $e->getMessage(), [
                'patient_header_id' => $event->patientHeader->Id,
            ]);
        }
    }
}
