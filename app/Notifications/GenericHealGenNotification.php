<?php

namespace App\Notifications;

use App\Services\NotificationService\NotificationPayload;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification;

class GenericHealGenNotification extends Notification implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public readonly NotificationPayload $payload;

    /**
     * @param NotificationPayload|array<string, mixed> $payload
     */
    public function __construct(NotificationPayload|array $payload)
    {
        $this->payload = $payload instanceof NotificationPayload
            ? $payload
            : NotificationPayload::fromArray($payload);

        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param mixed $notifiable
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    /**
     * Determine which queue connection should be used per channel.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return [
            'database' => (string) config('notifications.queue_connection', 'sync'),
        ];
    }

    /**
     * Get the database representation of the notification.
     *
     * @param mixed $notifiable
     * @return array<string, mixed>
     */
    public function toDatabase(mixed $notifiable): array
    {
        return $this->payload->toArray();
    }

    /**
     * Get the array representation of the notification.
     *
     * @param mixed $notifiable
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        return $this->payload->toArray();
    }

    public function getPayload(): NotificationPayload
    {
        return $this->payload;
    }
}
