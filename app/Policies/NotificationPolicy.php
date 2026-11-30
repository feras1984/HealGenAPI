<?php

namespace App\Policies;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

class NotificationPolicy
{
    private const ALLOWED_ROLES = ['administrator', 'expert', 'inspector', 'employee'];

    /**
     * Determine whether the user can view their own notification collection.
     */
    public function viewAny(User $user): bool
    {
        return (bool) $user->is_active && $user->hasAdminRole(self::ALLOWED_ROLES);
    }

    /**
     * Determine whether the user can view a specific notification.
     */
    public function view(User $user, DatabaseNotification|AppNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    /**
     * Determine whether the user can update a specific notification (read/unread).
     */
    public function update(User $user, DatabaseNotification|AppNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    /**
     * Determine whether the user can mark a specific notification as read.
     */
    public function markAsRead(User $user, DatabaseNotification|AppNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    /**
     * Determine whether the user can mark a specific notification as unread.
     */
    public function markAsUnread(User $user, DatabaseNotification|AppNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    /**
     * Determine whether the user can delete/dismiss a specific notification.
     */
    public function delete(User $user, DatabaseNotification|AppNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    /**
     * Determine whether the user can delete/dismiss a specific notification.
     */
    public function destroy(User $user, DatabaseNotification|AppNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    /**
     * Enforce strict ownership: notification belongs to the active authenticatable user.
     * Crucial: Administrators cannot bypass this check to access or mutate other users' notifications.
     */
    protected function isOwner(User $user, DatabaseNotification|AppNotification $notification): bool
    {
        if (!$user->is_active || !$user->hasAdminRole(self::ALLOWED_ROLES)) {
            return false;
        }

        if ($notification->notifiable_type !== User::class) {
            return false;
        }

        return (int) $notification->notifiable_id === (int) $user->id;
    }
}
