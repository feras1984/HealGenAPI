<?php

namespace App\Http\Controllers;

use App\Http\Requests\Notification\NotificationIndexRequest;
use App\Models\AppNotification;
use App\Services\NotificationService\NotificationFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationController extends Controller
{
    /**
     * Retrieve paginated notifications belonging strictly to the authenticated user.
     */
    public function index(NotificationIndexRequest $request): JsonResponse
    {
        $this->authorize('viewAny', AppNotification::class);

        $user = $request->user();
        $query = $user->notifications();

        if ($request->validated('status') === 'unread') {
            $query->unread();
        }

        if ($category = $request->validated('category')) {
            $query->byCategory(strtolower(trim($category)));
        }

        if ($priority = $request->validated('priority')) {
            $query->byPriority(strtolower(trim($priority)));
        }

        // Stable ordering: latest first with deterministic ID tiebreaker
        $query->reorder()->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        $perPage = (int) ($request->validated('per_page') ?? config('notifications.default_per_page', 20));

        $paginator = $query->paginate($perPage)->through(function (AppNotification $notification) {
            return NotificationFormatter::format($notification);
        });

        return response()->json(array_merge([
            'status' => true,
        ], $paginator->toArray()));
    }

    /**
     * Retrieve fast unread notification count strictly for the authenticated user.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AppNotification::class);

        $user = $request->user();
        $count = $user->unreadNotifications()->count();

        return response()->json([
            'status' => true,
            'count' => $count,
        ]);
    }

    /**
     * Mark an individual notification as read.
     */
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        $notification = $this->resolveScopedNotification($request, $id);
        if (!$notification) {
            return response()->json([
                'status' => false,
                'message' => 'Notification not found.',
            ], 404);
        }

        $this->authorize('update', $notification);

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return response()->json([
            'status' => true,
            'message' => 'Notification marked as read.',
            'notification' => NotificationFormatter::format($notification),
        ]);
    }

    /**
     * Mark an individual notification as unread.
     */
    public function markAsUnread(Request $request, string $id): JsonResponse
    {
        $notification = $this->resolveScopedNotification($request, $id);
        if (!$notification) {
            return response()->json([
                'status' => false,
                'message' => 'Notification not found.',
            ], 404);
        }

        $this->authorize('update', $notification);

        if ($notification->read_at !== null) {
            $notification->forceFill(['read_at' => null])->save();
        }

        return response()->json([
            'status' => true,
            'message' => 'Notification marked as unread.',
            'notification' => NotificationFormatter::format($notification),
        ]);
    }

    /**
     * Mark all unread notifications of the authenticated user as read in an atomic query.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AppNotification::class);

        $user = $request->user();

        $affectedCount = DB::transaction(function () use ($user) {
            return $user->unreadNotifications()->update(['read_at' => now()]);
        });

        return response()->json([
            'status' => true,
            'message' => 'All unread notifications marked as read.',
            'affected_count' => $affectedCount,
        ]);
    }

    /**
     * Delete / dismiss an individual notification belonging strictly to the authenticated user.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $notification = $this->resolveScopedNotification($request, $id);
        if (!$notification) {
            return response()->json([
                'status' => false,
                'message' => 'Notification not found.',
            ], 404);
        }

        $this->authorize('delete', $notification);

        $notification->delete();

        return response()->json([
            'status' => true,
            'message' => 'Notification dismissed successfully.',
        ]);
    }

    /**
     * Resolve a notification strictly scoped to the authenticated user with UUID format validation.
     */
    protected function resolveScopedNotification(Request $request, string $id): ?AppNotification
    {
        if (!Str::isUuid($id)) {
            return null;
        }

        $user = $request->user();
        if (!$user) {
            return null;
        }

        return $user->notifications()->where('id', $id)->first();
    }
}
