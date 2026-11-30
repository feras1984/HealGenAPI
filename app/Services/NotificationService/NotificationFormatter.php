<?php

namespace App\Services\NotificationService;

use App\Models\AppNotification;

class NotificationFormatter
{
    /**
     * Format an AppNotification into the canonical JSON / Inertia prop contract.
     *
     * @return array<string, mixed>
     */
    public static function format(AppNotification $notification): array
    {
        $payload = $notification->getPayload();
        $raw = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => (string) $notification->id,
            'type' => $payload?->type ?? ($raw['type'] ?? 'general'),
            'category' => $payload?->category ?? ($raw['category'] ?? 'system'),
            'title' => $payload?->title ?? ($raw['title'] ?? ''),
            'message' => $payload?->message ?? ($raw['message'] ?? ''),
            'priority' => $payload?->priority ?? ($raw['priority'] ?? 'normal'),
            'action' => $payload?->action ?? ($raw['action'] ?? null),
            'data' => $payload?->data ?? ($raw['data'] ?? []),
            'icon' => $payload?->icon ?? ($raw['icon'] ?? null),
            'read_at' => $notification->read_at?->toISOString() ?? ($notification->read_at ? (string) $notification->read_at : null),
            'created_at' => $notification->created_at?->toISOString() ?? ($notification->created_at ? (string) $notification->created_at : null),
        ];
    }
}
