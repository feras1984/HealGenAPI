<?php

namespace App\Listeners;

use App\Events\Test\TestRetestRequestedEvent;
use App\Services\NotificationService\NotificationDispatcher;
use Illuminate\Support\Facades\Log;

class SendTestRetestNotification
{
    public function __construct(
        protected NotificationDispatcher $dispatcher
    ) {
    }

    public function handle(TestRetestRequestedEvent $event): void
    {
        try {
            $this->dispatcher->dispatchTestRetestRequested($event);
        } catch (\Throwable $e) {
            Log::error('SendTestRetestNotification failed: ' . $e->getMessage(), [
                'patient_header_id' => $event->patientHeader->Id,
            ]);
        }
    }
}
