<?php

namespace App\Models;

use App\Services\NotificationService\NotificationPayload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;

class AppNotification extends DatabaseNotification
{
    protected $table = 'notifications';

    /**
     * Parse and return the structured notification payload DTO.
     */
    public function getPayload(): ?NotificationPayload
    {
        if (!is_array($this->data)) {
            return null;
        }

        try {
            return NotificationPayload::fromArray($this->data);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Safely extract the associated PatientHeader ID from notification metadata.
     */
    public function getPatientHeaderId(): ?int
    {
        $raw = is_array($this->data) ? $this->data : [];
        $meta = isset($raw['data']) && is_array($raw['data']) ? $raw['data'] : [];
        $candidate = $meta['patient_header_id'] ?? null;

        if (is_int($candidate) && $candidate > 0) {
            return $candidate;
        }

        if (is_string($candidate) && ctype_digit($candidate) && (int) $candidate > 0) {
            return (int) $candidate;
        }

        return null;
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function scopeRead(Builder $query): Builder
    {
        return $query->whereNotNull('read_at');
    }

    public function scopeByCategory(Builder $query, string $category): Builder
    {
        return $query->where('data->category', $category);
    }

    public function scopeByPriority(Builder $query, string $priority): Builder
    {
        return $query->where('data->priority', $priority);
    }
}
