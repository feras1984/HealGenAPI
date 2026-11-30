<?php

namespace App\Listeners;

use App\Events\Test\TestRejectedByExpertEvent;
use App\Services\NotificationService\NotificationDispatcher;
use Illuminate\Support\Facades\Log;

class SendTestRejectedNotification
{
    public function __construct(
        protected NotificationDispatcher $dispatcher
    ) {
    }

    public function handle(TestRejectedByExpertEvent $event): void
    {
        try {
            $this->dispatcher->dispatchTestRejectedByExpert($event);
        } catch (\Throwable $e) {
            Log::error('SendTestRejectedNotification failed: ' . $e->getMessage(), [
                'patient_header_id' => $event->patientHeader->Id,
            ]);
        }
    }
}
