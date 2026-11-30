<?php

namespace App\Services\NotificationService;

use App\Exceptions\Notification\InvalidNotificationActionException;

class NotificationRouteRegistry
{
    /**
     * Default registered symbolic route definitions for HealGenAPI.
     *
     * @var array<string, array{path: string, required_params: array<int, string>, optional_params?: array<int, string>, named_route: ?string}>
     */
    private static array $routes = [
        'notifications.review' => [
            'path' => '/notifications/{notification}',
            'required_params' => ['notification'],
            'optional_params' => [],
            'named_route' => 'admin.notifications.review',
        ],
        'tests.show' => [
            'path' => '/tests/{patient}',
            'required_params' => ['patient'],
            'optional_params' => [],
            'named_route' => 'patient.show',
        ],
        'tests.index' => [
            'path' => '/tests',
            'required_params' => [],
            'optional_params' => [],
            'named_route' => 'patient.test',
        ],
        'inspector.dashboard' => [
            'path' => '/inspector/dashboard',
            'required_params' => [],
            'optional_params' => [],
            'named_route' => 'admin.inspector.dashboard',
        ],
        'supervisor.dashboard' => [
            'path' => '/supervisor/dashboard',
            'required_params' => [],
            'optional_params' => [],
            'named_route' => 'admin.supervisor.dashboard',
        ],
    ];

    /**
     * Backup of defaults for test isolation reset.
     *
     * @var array<string, array{path: string, required_params: array<int, string>, optional_params?: array<int, string>, named_route: ?string}>|null
     */
    private static ?array $defaultRoutes = null;

    /**
     * Supported action types.
     *
     * @var array<int, string>
     */
    private static array $supportedActionTypes = ['navigate'];

    /**
     * Register a new symbolic route destination dynamically.
     *
     * @param string $symbolicKey
     * @param string $pathPattern
     * @param array<int, string> $requiredParams
     * @param array<int, string> $optionalParams
     * @param string|null $namedRoute
     */
    public static function registerRoute(
        string $symbolicKey,
        string $pathPattern,
        array $requiredParams = [],
        array $optionalParams = [],
        ?string $namedRoute = null
    ): void {
        self::initDefaults();

        $trimmedKey = trim($symbolicKey);
        if ($trimmedKey === '' || !preg_match('/^[a-zA-Z0-9_\-\.]+$/', $trimmedKey)) {
            throw new InvalidNotificationActionException(
                "Invalid symbolic route key: '{$symbolicKey}'. Must be alphanumeric with dots, hyphens, or underscores."
            );
        }

        if (self::isRegistered($trimmedKey)) {
            throw new InvalidNotificationActionException(
                "Symbolic route key '{$symbolicKey}' is already registered."
            );
        }

        self::$routes[$trimmedKey] = [
            'path' => $pathPattern,
            'required_params' => $requiredParams,
            'optional_params' => $optionalParams,
            'named_route' => $namedRoute,
        ];
    }

    /**
     * Check if a symbolic route key is registered.
     */
    public static function isRegistered(string $symbolicKey): bool
    {
        self::initDefaults();

        return array_key_exists(trim($symbolicKey), self::$routes);
    }

    /**
     * Validate and canonicalize an action payload definition.
     *
     * @param array<string, mixed> $action
     * @return array{type: string, route: string, parameters: array<string, mixed>, url: string}
     */
    public static function validateAction(array $action): array
    {
        self::initDefaults();

        $actionType = $action['type'] ?? 'navigate';
        if (!in_array($actionType, self::$supportedActionTypes, true)) {
            throw new InvalidNotificationActionException(
                "Unsupported action type '{$actionType}'. Supported types: " . implode(', ', self::$supportedActionTypes)
            );
        }

        $rawRoute = $action['route'] ?? null;
        if (!is_string($rawRoute) || trim($rawRoute) === '') {
            throw new InvalidNotificationActionException("Notification action is missing a valid 'route' string.");
        }

        $routeKey = trim($rawRoute);

        // Security check: reject raw external URLs or malformed protocol handlers
        if (preg_match('/^(https?:\/\/|\/\/|javascript:|mailto:|data:)/i', $routeKey)) {
            throw new InvalidNotificationActionException(
                "Arbitrary external URLs or protocol schemes are not allowed in notification action route: '{$routeKey}'."
            );
        }

        if (!self::isRegistered($routeKey)) {
            throw new InvalidNotificationActionException(
                "Unknown route key '{$routeKey}' in notification action. It is not registered in the NotificationRouteRegistry."
            );
        }

        $routeDef = self::$routes[$routeKey];
        $parameters = $action['parameters'] ?? [];

        if (!is_array($parameters)) {
            throw new InvalidNotificationActionException("Action 'parameters' must be an associative array.");
        }

        $requiredParams = $routeDef['required_params'] ?? [];
        $optionalParams = $routeDef['optional_params'] ?? [];
        $allowedParams = array_merge($requiredParams, $optionalParams);

        foreach (array_keys($parameters) as $paramKey) {
            $paramKeyStr = (string) $paramKey;
            if (!in_array($paramKeyStr, $allowedParams, true)) {
                $allowedStr = empty($allowedParams) ? 'none' : implode(', ', $allowedParams);
                throw new InvalidNotificationActionException(
                    "Unexpected parameter '{$paramKeyStr}' for route '{$routeKey}'. Allowed parameters: {$allowedStr}."
                );
            }
        }

        foreach ($requiredParams as $requiredParam) {
            if (!array_key_exists($requiredParam, $parameters) || $parameters[$requiredParam] === null || $parameters[$requiredParam] === '') {
                throw new InvalidNotificationActionException(
                    "Missing required parameter '{$requiredParam}' for route '{$routeKey}'."
                );
            }
        }

        foreach ($parameters as $paramKey => $paramVal) {
            if (!is_scalar($paramVal)) {
                throw new InvalidNotificationActionException(
                    "Parameter '{$paramKey}' for route '{$routeKey}' must be a scalar value."
                );
            }

            if (is_string($paramVal) && preg_match('/(\.\.|\/|\\\\|[\x00-\x1F\x7F])/', $paramVal)) {
                throw new InvalidNotificationActionException(
                    "Invalid parameter value for '{$paramKey}': directory traversal and control characters are prohibited."
                );
            }
        }

        $resolvedUrl = $routeDef['path'];
        foreach ($parameters as $k => $v) {
            $resolvedUrl = str_replace("{{$k}}", (string) $v, $resolvedUrl);
        }

        return [
            'type' => $actionType,
            'route' => $routeKey,
            'parameters' => $parameters,
            'url' => $resolvedUrl,
        ];
    }

    /**
     * Resolve the safe relative URL path for a registered route key and parameters.
     *
     * @param string $routeKey
     * @param array<string, mixed> $parameters
     * @return string
     */
    public static function resolveUrl(string $routeKey, array $parameters = []): string
    {
        $validated = self::validateAction([
            'type' => 'navigate',
            'route' => $routeKey,
            'parameters' => $parameters,
        ]);

        return $validated['url'];
    }

    /**
     * Return all registered route definitions.
     *
     * @return array<string, array{path: string, required_params: array<int, string>, optional_params?: array<int, string>, named_route: ?string}>
     */
    public static function getRegisteredRoutes(): array
    {
        self::initDefaults();

        return self::$routes;
    }

    /**
     * Reset registry to initial defaults (primarily for test cleanup).
     */
    public static function resetToDefaults(): void
    {
        if (self::$defaultRoutes !== null) {
            self::$routes = self::$defaultRoutes;
        }
    }

    private static function initDefaults(): void
    {
        if (self::$defaultRoutes === null) {
            self::$defaultRoutes = self::$routes;
        }
    }
}
