export interface NotificationRouteAction {
    type?: string;
    route?: string;
    url?: string;
    parameters?: Record<string, string | number>;
}

type RouteResolver = (params: Record<string, string | number>, notificationId?: string) => string | null;

const isSafeSegment = (value: unknown): value is string | number => {
    if (typeof value !== 'string' && typeof value !== 'number') {
        return false;
    }

    const str = String(value).trim();
    if (!str) {
        return false;
    }

    // Prohibit directory traversal, slashes, or control characters
    return !/(\.\.|\/|\\|[\x00-\x1F\x7F])/.test(str);
};

const STATIC_ROUTE_REGISTRY: Record<string, RouteResolver> = {
    'notifications.review': (params, notificationId) => {
        const id = params.notification ?? notificationId;
        if (!isSafeSegment(id)) {
            return null;
        }
        return `/notifications/${encodeURIComponent(String(id).trim())}`;
    },
    'tests.show': (params) => {
        const id = params.patient;
        if (!isSafeSegment(id)) {
            return null;
        }
        return `/tests/${encodeURIComponent(String(id).trim())}`;
    },
    'tests.index': () => '/tests',
    'inspector.dashboard': () => '/inspector/dashboard',
    'supervisor.dashboard': () => '/supervisor/dashboard',
};

export const normalizeLocale = (locale?: string | null): 'en' | 'ar' => {
    if (locale && locale.toLowerCase().startsWith('ar')) {
        return 'ar';
    }
    return 'en';
};

/**
 * Resolves a notification action strictly to a safe, locale-prefixed internal path
 * using HealGen's static route whitelist.
 */
export const resolveNotificationUrl = (
    action: NotificationRouteAction | null | undefined,
    locale: string = 'en',
    notificationId?: string
): string | null => {
    const activeLang = normalizeLocale(locale);

    // Fallback: if action is null but notificationId is provided, still allow safe routing to dedicated review page
    if (!action || typeof action !== 'object') {
        if (isSafeSegment(notificationId)) {
            return `/${activeLang}/notifications/${encodeURIComponent(String(notificationId).trim())}`;
        }
        return null;
    }

    const routeKey = action.route;
    if (!routeKey || typeof routeKey !== 'string') {
        return null;
    }

    const trimmedRouteKey = routeKey.trim();
    if (/^(https?:\/\/|\/\/|javascript:|mailto:|data:)/i.test(trimmedRouteKey)) {
        return null;
    }

    const resolver = STATIC_ROUTE_REGISTRY[trimmedRouteKey];
    if (!resolver) {
        return null;
    }

    try {
        const params =
            action.parameters && typeof action.parameters === 'object'
                ? action.parameters
                : {};
        const relativePath = resolver(params, notificationId);

        if (
            typeof relativePath !== 'string' ||
            !relativePath.startsWith('/') ||
            relativePath.startsWith('//')
        ) {
            return null;
        }

        return `/${activeLang}${relativePath}`;
    } catch {
        return null;
    }
};

/**
 * Determines whether clicking a notification will navigate to the dedicated review page
 * (which atomically marks read server-side).
 */
export const isDedicatedReviewAction = (
    action: NotificationRouteAction | null | undefined
): boolean => {
    if (!action || typeof action !== 'object') {
        return true;
    }

    return action.route === 'notifications.review';
};
