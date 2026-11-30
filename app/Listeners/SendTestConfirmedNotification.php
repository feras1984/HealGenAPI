<?php

namespace App\Listeners;

use App\Events\Test\TestConfirmedByExpertEvent;
use App\Services\NotificationService\NotificationDispatcher;
use Illuminate\Support\Facades\Log;

class SendTestConfirmedNotification
{
    public function __construct(
        protected NotificationDispatcher $dispatcher
    ) {
    }

    public function handle(TestConfirmedByExpertEvent $event): void
    {
        try {
            $this->dispatcher->dispatchTestConfirmedByExpert($event);
        } catch (\Throwable $e) {
            Log::error('SendTestConfirmedNotification failed: ' . $e->getMessage(), [
                'patient_header_id' => $event->patientHeader->Id,
            ]);
        }
    }
}
