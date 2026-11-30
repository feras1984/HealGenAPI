<?php

namespace App\Listeners;

use App\Events\Test\TestImportedEvent;
use App\Services\NotificationService\NotificationDispatcher;
use Illuminate\Support\Facades\Log;

class SendTestImportedNotification
{
    public function __construct(
        protected NotificationDispatcher $dispatcher
    ) {
    }

    public function handle(TestImportedEvent $event): void
    {
        try {
            $this->dispatcher->dispatchTestImported($event);
        } catch (\Throwable $e) {
            Log::error('SendTestImportedNotification failed: ' . $e->getMessage(), [
                'patient_header_id' => $event->patientHeader->Id,
            ]);
        }
    }
}
