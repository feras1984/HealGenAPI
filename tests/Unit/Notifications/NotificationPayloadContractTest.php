<?php

namespace Tests\Unit\Notifications;

use App\Exceptions\Notification\InvalidNotificationPayloadException;
use App\Services\NotificationService\NotificationPayload;
use PHPUnit\Framework\TestCase;

class NotificationPayloadContractTest extends TestCase
{
    public function test_valid_payload_instantiation_and_serialization(): void
    {
        $uuid = '11111111-2222-4333-8444-555555555555';

        $payload = new NotificationPayload(
            type: 'test.imported',
            category: 'Tests',
            title: 'New Test Ready',
            message: 'Test #10 is ready for review.',
            priority: 'HIGH',
            action: [
                'type' => 'navigate',
                'route' => 'notifications.review',
                'parameters' => ['notification' => $uuid],
            ],
            data: ['patient_header_id' => 10],
            icon: 'flask'
        );

        $array = $payload->toArray();

        $this->assertSame(1, $array['schema_version']);
        $this->assertSame('test.imported', $array['type']);
        $this->assertSame('tests', $array['category']);
        $this->assertSame('New Test Ready', $array['title']);
        $this->assertSame('Test #10 is ready for review.', $array['message']);
        $this->assertSame('high', $array['priority']);
        $this->assertSame("/notifications/{$uuid}", $array['action']['url']);
        $this->assertSame(['patient_header_id' => 10], $array['data']);
        $this->assertSame('flask', $array['icon']);
    }

    public function test_from_array_factory_reconstructs_payload(): void
    {
        $payload = NotificationPayload::fromArray([
            'schema_version' => 1,
            'type' => 'test.expert_confirmed',
            'category' => 'decisions',
            'title' => 'Confirmed',
            'message' => 'Test confirmed.',
            'priority' => 'normal',
            'data' => ['patient_header_id' => 5],
            'icon' => 'check-circle',
        ]);

        $this->assertSame('test.expert_confirmed', $payload->type);
        $this->assertSame('decisions', $payload->category);
        $this->assertSame('normal', $payload->priority);
        $this->assertNull($payload->action);
    }

    public function test_title_and_message_strip_html_and_script_tags(): void
    {
        $payload = new NotificationPayload(
            type: 'test.imported',
            category: 'tests',
            title: '<script>alert(1)</script><b>Safe Title</b>',
            message: '<style>body{display:none}</style><p>Safe Body</p>'
        );

        $this->assertSame('Safe Title', $payload->title);
        $this->assertSame('Safe Body', $payload->message);
    }

    public function test_title_with_only_html_tags_throws_exception(): void
    {
        $this->expectException(InvalidNotificationPayloadException::class);

        new NotificationPayload(
            type: 'test.imported',
            category: 'tests',
            title: '<script>alert(1)</script>',
            message: 'Valid body'
        );
    }

    public function test_invalid_priority_throws_exception(): void
    {
        $this->expectException(InvalidNotificationPayloadException::class);

        new NotificationPayload(
            type: 'test.imported',
            category: 'tests',
            title: 'Title',
            message: 'Body',
            priority: 'critical'
        );
    }

    public function test_invalid_schema_version_throws_exception(): void
    {
        $this->expectException(InvalidNotificationPayloadException::class);

        new NotificationPayload(
            type: 'test.imported',
            category: 'tests',
            title: 'Title',
            message: 'Body',
            schemaVersion: 99
        );
    }

    public function test_invalid_icon_characters_throw_exception(): void
    {
        $this->expectException(InvalidNotificationPayloadException::class);

        new NotificationPayload(
            type: 'test.imported',
            category: 'tests',
            title: 'Title',
            message: 'Body',
            icon: '../evil/icon'
        );
    }

    public function test_stream_resource_in_data_throws_exception(): void
    {
        $stream = fopen('php://memory', 'r');
        try {
            $this->expectException(InvalidNotificationPayloadException::class);

            new NotificationPayload(
                type: 'test.imported',
                category: 'tests',
                title: 'Title',
                message: 'Body',
                data: ['handle' => $stream]
            );
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
