<?php

namespace Tests\Feature\Notifications;

use App\Models\Admin;
use App\Models\AppNotification;
use App\Models\User;
use App\Notifications\GenericHealGenNotification;
use App\Services\NotificationService\NotificationDispatcher;
use App\Services\NotificationService\NotificationPayload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationApiControllerTest extends TestCase
{
    protected User $adminUser;
    protected User $expertUser;
    protected User $inspectorUser;
    protected User $employeeUser;
    protected User $inactiveUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'queue.default' => 'sync',
            'notifications.queue_connection' => 'sync',
        ]);
        DB::purge();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        $this->createSchema();
        $this->seedUsers();
    }

    protected function createSchema(): void
    {
        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->string('code', 10)->unique();
            $table->string('direction', 10)->default('ltr');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('role')->default('Administrator');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('reference_id')->nullable();
            $table->string('reference_type')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_type')->nullable();
            $table->string('name')->nullable();
            $table->string('url')->nullable();
            $table->boolean('is_image')->default(false);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_11_30_000001_create_notifications_table.php');
        $migration->up();
    }

    protected function seedUsers(): void
    {
        $this->adminUser = $this->makeUser('Admin', 'User', 'Administrator', 'admin@test.local');
        $this->expertUser = $this->makeUser('Expert', 'User', 'Expert', 'expert@test.local');
        $this->inspectorUser = $this->makeUser('Inspector', 'User', 'Inspector', 'inspector@test.local');
        $this->employeeUser = $this->makeUser('Employee', 'User', 'Employee', 'employee@test.local');
        $this->inactiveUser = $this->makeUser('Inactive', 'User', 'Expert', 'inactive@test.local', false);
    }

    protected function makeUser(string $first, string $last, string $role, string $email, bool $active = true): User
    {
        $admin = Admin::create([
            'first_name' => $first,
            'last_name' => $last,
            'role' => $role,
        ]);

        return User::create([
            'reference_id' => $admin->id,
            'reference_type' => Admin::class,
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => $active,
        ]);
    }

    protected function createNotificationFor(
        User $user,
        string $category = 'tests',
        string $priority = 'normal',
        ?string $readAt = null,
        ?string $uuid = null
    ): AppNotification {
        $id = $uuid ?? (string) Str::uuid();
        $payload = new NotificationPayload(
            type: 'test.imported',
            category: $category,
            title: "Notification {$id}",
            message: 'Test ready for review.',
            priority: $priority,
            action: [
                'type' => 'navigate',
                'route' => 'notifications.review',
                'parameters' => ['notification' => $id],
            ],
            data: ['patient_header_id' => 1]
        );

        $notification = new GenericHealGenNotification($payload);
        $notification->id = $id;
        $user->notify($notification);

        /** @var AppNotification $record */
        $record = AppNotification::findOrFail($id);
        if ($readAt !== null) {
            $record->forceFill(['read_at' => $readAt])->save();
        }

        return $record->fresh();
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/notifications')->assertStatus(401);
        $this->getJson('/notifications/unread-count')->assertStatus(401);
        $this->postJson('/notifications/mark-all-read')->assertStatus(401);
    }

    public function test_inactive_user_is_forbidden_across_all_endpoints(): void
    {
        $notif = $this->createNotificationFor($this->inactiveUser);

        $this->actingAs($this->inactiveUser)->getJson('/notifications')->assertStatus(403);
        $this->actingAs($this->inactiveUser)->getJson('/notifications/unread-count')->assertStatus(403);
        $this->actingAs($this->inactiveUser)->patchJson("/notifications/{$notif->id}/read")->assertStatus(403);
        $this->actingAs($this->inactiveUser)->postJson('/notifications/mark-all-read')->assertStatus(403);
        $this->actingAs($this->inactiveUser)->deleteJson("/notifications/{$notif->id}")->assertStatus(403);
    }

    public function test_all_four_active_roles_can_list_and_count_own_notifications(): void
    {
        foreach ([$this->adminUser, $this->expertUser, $this->inspectorUser, $this->employeeUser] as $user) {
            $this->createNotificationFor($user);

            $this->actingAs($user)
                ->getJson('/notifications')
                ->assertOk()
                ->assertJsonPath('status', true)
                ->assertJsonCount(1, 'data');

            $this->actingAs($user)
                ->getJson('/notifications/unread-count')
                ->assertOk()
                ->assertJson(['status' => true, 'count' => 1]);
        }
    }

    public function test_filters_and_pagination_work_correctly(): void
    {
        $this->createNotificationFor($this->expertUser, 'tests', 'normal');
        $this->createNotificationFor($this->expertUser, 'reviews', 'urgent');
        $this->createNotificationFor($this->expertUser, 'decisions', 'high', now()->toDateTimeString());

        $this->actingAs($this->expertUser)
            ->getJson('/notifications?status=unread')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->expertUser)
            ->getJson('/notifications?category=reviews')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->expertUser)
            ->getJson('/notifications?priority=urgent')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->expertUser)
            ->getJson('/notifications?per_page=1&page=1')
            ->assertOk()
            ->assertJsonPath('per_page', 1)
            ->assertJsonPath('total', 3)
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->expertUser)
            ->getJson('/notifications?priority=invalid')
            ->assertStatus(422);
    }

    public function test_strict_ownership_enforced_with_zero_admin_bypass(): void
    {
        $employeeNotif = $this->createNotificationFor($this->employeeUser);

        // Another non-admin cannot read/mutate/dismiss employee's notification
        $this->actingAs($this->inspectorUser)
            ->patchJson("/notifications/{$employeeNotif->id}/read")
            ->assertStatus(404);

        // Administrator CANNOT bypass ownership on employee's notification
        $this->actingAs($this->adminUser)
            ->patchJson("/notifications/{$employeeNotif->id}/read")
            ->assertStatus(404);

        $this->actingAs($this->adminUser)
            ->deleteJson("/notifications/{$employeeNotif->id}")
            ->assertStatus(404);

        // Policy unit assertion directly
        $this->assertFalse($this->adminUser->can('view', $employeeNotif));
        $this->assertFalse($this->adminUser->can('update', $employeeNotif));
        $this->assertFalse($this->adminUser->can('delete', $employeeNotif));
        $this->assertTrue($this->employeeUser->can('view', $employeeNotif));

        // Malformed UUID returns 404 safely
        $this->actingAs($this->employeeUser)
            ->patchJson('/notifications/not-a-valid-uuid/read')
            ->assertStatus(404);
    }

    public function test_read_unread_mark_all_read_and_dismiss_lifecycle(): void
    {
        $n1 = $this->createNotificationFor($this->expertUser);
        $n2 = $this->createNotificationFor($this->expertUser);
        $otherUserNotif = $this->createNotificationFor($this->inspectorUser);

        // Mark n1 read (idempotent)
        $this->actingAs($this->expertUser)
            ->patchJson("/notifications/{$n1->id}/read")
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->assertNotNull($n1->fresh()->read_at);

        // Mark n1 unread
        $this->actingAs($this->expertUser)
            ->patchJson("/notifications/{$n1->id}/unread")
            ->assertOk();
        $this->assertNull($n1->fresh()->read_at);

        // Mark all read only affects expertUser, never inspectorUser
        $this->actingAs($this->expertUser)
            ->postJson('/notifications/mark-all-read')
            ->assertOk()
            ->assertJsonPath('affected_count', 2);

        $this->assertNotNull($n1->fresh()->read_at);
        $this->assertNotNull($n2->fresh()->read_at);
        $this->assertNull($otherUserNotif->fresh()->read_at);

        // Dismiss n2
        $this->actingAs($this->expertUser)
            ->deleteJson("/notifications/{$n2->id}")
            ->assertOk();
        $this->assertNull(AppNotification::find($n2->id));
    }

    public function test_deterministic_uuid_is_stable_and_valid(): void
    {
        $uuid1 = NotificationDispatcher::generateDeterministicUuid('test.imported:1:42');
        $uuid2 = NotificationDispatcher::generateDeterministicUuid('test.imported:1:42');

        $this->assertSame($uuid1, $uuid2);
        $this->assertTrue(Str::isUuid($uuid1));
    }
}
