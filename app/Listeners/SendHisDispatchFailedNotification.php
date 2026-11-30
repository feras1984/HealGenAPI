<?php

namespace App\Listeners;

use App\Events\Test\TestHisDispatchFailedEvent;
use App\Services\NotificationService\NotificationDispatcher;
use Illuminate\Support\Facades\Log;

class SendHisDispatchFailedNotification
{
    public function __construct(
        protected NotificationDispatcher $dispatcher
    ) {
    }

    public function handle(TestHisDispatchFailedEvent $event): void
    {
        try {
            $this->dispatcher->dispatchHisDispatchFailed($event);
        } catch (\Throwable $e) {
            Log::error('SendHisDispatchFailedNotification failed: ' . $e->getMessage(), [
                'patient_header_id' => $event->patientHeader->Id,
            ]);
        }
    }
}
