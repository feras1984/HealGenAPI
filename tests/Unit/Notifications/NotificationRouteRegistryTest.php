<?php

namespace Tests\Unit\Notifications;

use App\Exceptions\Notification\InvalidNotificationActionException;
use App\Services\NotificationService\NotificationRouteRegistry;
use PHPUnit\Framework\TestCase;

class NotificationRouteRegistryTest extends TestCase
{
    protected function tearDown(): void
    {
        NotificationRouteRegistry::resetToDefaults();
        parent::tearDown();
    }

    public function test_registered_healgen_routes_resolve_correctly(): void
    {
        $uuid = '11111111-2222-4333-8444-555555555555';

        $this->assertSame(
            "/notifications/{$uuid}",
            NotificationRouteRegistry::resolveUrl('notifications.review', ['notification' => $uuid])
        );
        $this->assertSame(
            '/tests/42',
            NotificationRouteRegistry::resolveUrl('tests.show', ['patient' => '42'])
        );
        $this->assertSame('/tests', NotificationRouteRegistry::resolveUrl('tests.index'));
        $this->assertSame('/inspector/dashboard', NotificationRouteRegistry::resolveUrl('inspector.dashboard'));
        $this->assertSame('/supervisor/dashboard', NotificationRouteRegistry::resolveUrl('supervisor.dashboard'));
    }

    public function test_unknown_route_key_is_rejected(): void
    {
        $this->expectException(InvalidNotificationActionException::class);
        NotificationRouteRegistry::resolveUrl('quotations.show', ['quotation' => '1']);
    }

    public function test_missing_required_parameter_is_rejected(): void
    {
        $this->expectException(InvalidNotificationActionException::class);
        NotificationRouteRegistry::resolveUrl('notifications.review', []);
    }

    public function test_unexpected_parameter_is_rejected(): void
    {
        $this->expectException(InvalidNotificationActionException::class);
        NotificationRouteRegistry::resolveUrl('tests.index', ['extra' => '1']);
    }

    public function test_external_urls_and_javascript_schemes_are_rejected(): void
    {
        $this->expectException(InvalidNotificationActionException::class);
        NotificationRouteRegistry::validateAction([
            'type' => 'navigate',
            'route' => 'https://evil.example.com',
        ]);
    }

    public function test_javascript_scheme_is_rejected(): void
    {
        $this->expectException(InvalidNotificationActionException::class);
        NotificationRouteRegistry::validateAction([
            'type' => 'navigate',
            'route' => 'javascript:alert(1)',
        ]);
    }

    public function test_directory_traversal_in_parameter_is_rejected(): void
    {
        $this->expectException(InvalidNotificationActionException::class);
        NotificationRouteRegistry::resolveUrl('tests.show', ['patient' => '../admin']);
    }

    public function test_unsupported_action_type_is_rejected(): void
    {
        $this->expectException(InvalidNotificationActionException::class);
        NotificationRouteRegistry::validateAction([
            'type' => 'redirect_external',
            'route' => 'tests.index',
        ]);
    }
}
