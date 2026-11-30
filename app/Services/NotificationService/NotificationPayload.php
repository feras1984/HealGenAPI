<?php

namespace App\Services\NotificationService;

use App\Enums\NotificationPriorityEnum;
use App\Exceptions\Notification\InvalidNotificationActionException;
use App\Exceptions\Notification\InvalidNotificationPayloadException;

class NotificationPayload
{
    public const CURRENT_SCHEMA_VERSION = 1;

    public readonly int $schemaVersion;
    public readonly string $type;
    public readonly string $category;
    public readonly string $title;
    public readonly string $message;
    public readonly string $priority;
    public readonly ?array $action;
    public readonly array $data;
    public readonly ?string $icon;

    /**
     * @param string $type E.g. 'test.imported', 'test.inspector_forwarded', 'test.expert_confirmed'
     * @param string $category E.g. 'tests', 'reviews', 'decisions', 'system'
     * @param string $title Concise plain-text headline
     * @param string $message Detailed plain-text body
     * @param string $priority 'low' | 'normal' | 'high' | 'urgent'
     * @param array<string, mixed>|null $action Optional navigation action
     * @param array<string, mixed> $data Domain metadata
     * @param string|null $icon Optional icon identifier
     * @param int $schemaVersion Schema version (defaults to 1)
     */
    public function __construct(
        string $type,
        string $category,
        string $title,
        string $message,
        string $priority = 'normal',
        ?array $action = null,
        array $data = [],
        ?string $icon = null,
        int $schemaVersion = self::CURRENT_SCHEMA_VERSION
    ) {
        $this->schemaVersion = $this->validateSchemaVersion($schemaVersion);
        $this->type = $this->validateType($type);
        $this->category = $this->validateCategory($category);
        $this->title = $this->sanitizeAndValidateTitle($title);
        $this->message = $this->sanitizeAndValidateMessage($message);
        $this->priority = $this->validatePriority($priority);
        $this->action = $this->validateAction($action);
        $this->data = $this->validateData($data);
        $this->icon = $this->validateIcon($icon);
    }

    /**
     * Construct payload from an associative array with schema compatibility.
     *
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $schemaVersion = isset($payload['schema_version'])
            ? (int) $payload['schema_version']
            : self::CURRENT_SCHEMA_VERSION;
        $type = (string) ($payload['type'] ?? '');
        $category = (string) ($payload['category'] ?? '');
        $title = (string) ($payload['title'] ?? '');
        $message = (string) ($payload['message'] ?? '');
        $priority = (string) ($payload['priority'] ?? 'normal');
        $action = isset($payload['action']) && is_array($payload['action']) ? $payload['action'] : null;
        $data = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];
        $icon = isset($payload['icon']) && is_string($payload['icon']) ? $payload['icon'] : null;

        return new self(
            type: $type,
            category: $category,
            title: $title,
            message: $message,
            priority: $priority,
            action: $action,
            data: $data,
            icon: $icon,
            schemaVersion: $schemaVersion
        );
    }

    /**
     * Serialize payload to standard array conforming to the contract.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'type' => $this->type,
            'category' => $this->category,
            'title' => $this->title,
            'message' => $this->message,
            'priority' => $this->priority,
            'action' => $this->action,
            'data' => $this->data,
            'icon' => $this->icon,
        ];
    }

    private function validateSchemaVersion(int $version): int
    {
        if ($version < 1 || $version > self::CURRENT_SCHEMA_VERSION) {
            throw new InvalidNotificationPayloadException(
                "Unsupported schema_version: {$version}. Supported versions: 1.." . self::CURRENT_SCHEMA_VERSION
            );
        }

        return $version;
    }

    private function validateType(string $type): string
    {
        $trimmed = trim($type);
        if ($trimmed === '') {
            throw new InvalidNotificationPayloadException("Notification payload 'type' cannot be empty.");
        }

        if (strlen($trimmed) > 100) {
            throw new InvalidNotificationPayloadException("Notification payload 'type' exceeds maximum length of 100 characters.");
        }

        if (!preg_match('/^[a-zA-Z0-9_\-\.]+$/', $trimmed)) {
            throw new InvalidNotificationPayloadException(
                "Notification payload 'type' ('{$type}') must only contain alphanumeric characters, dots, hyphens, and underscores."
            );
        }

        return $trimmed;
    }

    private function validateCategory(string $category): string
    {
        $trimmed = strtolower(trim($category));
        if ($trimmed === '') {
            throw new InvalidNotificationPayloadException("Notification payload 'category' cannot be empty.");
        }

        if (strlen($trimmed) > 50) {
            throw new InvalidNotificationPayloadException("Notification payload 'category' exceeds maximum length of 50 characters.");
        }

        if (!preg_match('/^[a-z0-9_\-]+$/', $trimmed)) {
            throw new InvalidNotificationPayloadException(
                "Notification payload 'category' ('{$category}') must be a lowercase alphanumeric identifier."
            );
        }

        return $trimmed;
    }

    private function sanitizeAndValidateTitle(string $title): string
    {
        $stripped = preg_replace('/<(script|style)\b[^>]*>(.*?)<\/\1>/is', '', $title) ?? '';
        $sanitized = trim(strip_tags($stripped));
        $sanitized = preg_replace('/[\x00-\x1F\x7F]/', '', $sanitized) ?? '';

        if ($sanitized === '') {
            throw new InvalidNotificationPayloadException("Notification payload 'title' cannot be empty or solely HTML tags.");
        }

        if (mb_strlen($sanitized, 'UTF-8') > 255) {
            throw new InvalidNotificationPayloadException("Notification payload 'title' exceeds maximum length of 255 characters.");
        }

        return $sanitized;
    }

    private function sanitizeAndValidateMessage(string $message): string
    {
        $stripped = preg_replace('/<(script|style)\b[^>]*>(.*?)<\/\1>/is', '', $message) ?? '';
        $sanitized = trim(strip_tags($stripped));
        $sanitized = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $sanitized) ?? '';

        if ($sanitized === '') {
            throw new InvalidNotificationPayloadException("Notification payload 'message' cannot be empty or solely HTML tags.");
        }

        if (mb_strlen($sanitized, 'UTF-8') > 2000) {
            throw new InvalidNotificationPayloadException("Notification payload 'message' exceeds maximum length of 2000 characters.");
        }

        return $sanitized;
    }

    private function validatePriority(string $priority): string
    {
        $normalized = strtolower(trim($priority));
        $allowed = NotificationPriorityEnum::values();

        if (!in_array($normalized, $allowed, true)) {
            throw new InvalidNotificationPayloadException(
                "Invalid notification priority: '{$priority}'. Allowed values: " . implode(', ', $allowed)
            );
        }

        return $normalized;
    }

    private function validateAction(?array $action): ?array
    {
        if ($action === null) {
            return null;
        }

        try {
            return NotificationRouteRegistry::validateAction($action);
        } catch (InvalidNotificationActionException $e) {
            throw new InvalidNotificationPayloadException(
                "Invalid notification action definition: " . $e->getMessage(),
                0,
                $e
            );
        }
    }

    private function validateData(array $data): array
    {
        array_walk_recursive($data, function ($item) {
            if (is_resource($item)) {
                throw new InvalidNotificationPayloadException(
                    "Notification 'data' payload cannot contain stream or file resources."
                );
            }
        });

        return $data;
    }

    private function validateIcon(?string $icon): ?string
    {
        if ($icon === null) {
            return null;
        }

        $trimmed = trim($icon);
        if ($trimmed === '') {
            throw new InvalidNotificationPayloadException(
                "Notification payload 'icon', when provided, cannot be empty or solely whitespace."
            );
        }

        if (strlen($trimmed) > 50) {
            throw new InvalidNotificationPayloadException("Notification payload 'icon' exceeds maximum length of 50 characters.");
        }

        if (!preg_match('/^[a-z0-9_-]+$/i', $trimmed)) {
            throw new InvalidNotificationPayloadException(
                "Notification payload 'icon' ('{$icon}') must only contain alphanumeric characters, underscores, and hyphens."
            );
        }

        return $trimmed;
    }
}
