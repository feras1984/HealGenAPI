<?php

namespace App\Listeners;

use App\Events\Test\TestForwardedByInspectorEvent;
use App\Services\NotificationService\NotificationDispatcher;
use Illuminate\Support\Facades\Log;

class SendTestForwardedNotification
{
    public function __construct(
        protected NotificationDispatcher $dispatcher
    ) {
    }

    public function handle(TestForwardedByInspectorEvent $event): void
    {
        try {
            $this->dispatcher->dispatchTestForwardedByInspector($event);
        } catch (\Throwable $e) {
            Log::error('SendTestForwardedNotification failed: ' . $e->getMessage(), [
                'patient_header_id' => $event->patientHeader->Id,
            ]);
        }
    }
}
