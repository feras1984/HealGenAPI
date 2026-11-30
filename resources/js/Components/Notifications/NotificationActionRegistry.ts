import { router } from "@inertiajs/react";
import { NotificationAction } from "@/models/Notification/Notification";
import {
    isDedicatedReviewAction,
    normalizeLocale,
    resolveNotificationUrl,
} from "@/Utils/NotificationRouteHelper";

export { isDedicatedReviewAction, normalizeLocale, resolveNotificationUrl };

/**
 * Executes safe Inertia navigation for a notification action.
 */
export const executeNotificationNavigation = (
    action: NotificationAction | null,
    locale: string = 'en',
    notificationId?: string,
    onBeforeNavigate?: () => void
): boolean => {
    const url = resolveNotificationUrl(action, locale, notificationId);
    if (!url) {
        return false;
    }

    if (onBeforeNavigate) {
        onBeforeNavigate();
    }

    router.visit(url);
    return true;
};
