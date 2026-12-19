<?php

namespace Tests\Feature\Notifications;

use App\Events\Test\TestImportedEvent;
use App\Facades\InspectorService\InspectorService;
use App\Facades\SupervisorService\SupervisorService;
use App\Jobs\SendPatientToHISJob;
use App\Models\Admin;
use App\Models\AppNotification;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\DeviceUser;
use App\Models\File;
use App\Models\Location;
use App\Models\LocationInspector;
use App\Models\PatientHeader;
use App\Models\PatientTest;
use App\Models\User;
use App\Notifications\GenericHealGenNotification;
use App\Services\NotificationService\NotificationDispatcher;
use App\Services\NotificationService\NotificationPayload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationReviewPageTest extends TestCase
{
    protected Location $location1;
    protected Location $location2;
    protected Device $device1;
    protected User $adminUser;
    protected User $expertUser;
    protected User $inspectorUser;
    protected User $employeeUser;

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

        app(NotificationDispatcher::class)->resetLifecycleCache();
        $this->withoutVite();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        $this->createSchema();
        $this->seedData();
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

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('device_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_type_id')->nullable();
            $table->foreignId('location_id')->nullable();
            $table->string('name', 150);
            $table->string('device_code', 50)->unique();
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

        Schema::create('device_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('location_inspectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('unassigned_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('PatientHeader', function (Blueprint $table) {
            $table->increments('Id');
            $table->string('TestOperator')->nullable();
            $table->unsignedBigInteger('DeviceId')->nullable();
            $table->string('DeviceCode')->nullable();
            $table->string('PatientId')->nullable();
            $table->string('DonorId')->nullable();
            $table->string('CollectionSite')->nullable();
            $table->string('CupLotNumber')->nullable();
            $table->timestamp('DateTime')->nullable();
            $table->string('SourceFile')->nullable();
            $table->string('IngestionSource')->default('excel');
            $table->timestamp('ProcessedAt')->nullable();
            $table->string('Status')->default('Imported');
            $table->string('FileHash')->nullable();
            $table->text('ErrorMessage')->nullable();
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
        });

        Schema::create('drugs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->unique();
            $table->integer('cut_off')->nullable();
            $table->timestamps();
        });

        Schema::create('PatientTests', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('PatientHeaderId');
            $table->string('DrugName', 150)->nullable();
            $table->integer('CutOff')->nullable();
            $table->string('Substance');
            $table->string('SoftwareResult')->nullable();
            $table->string('VisualResult')->nullable();
            $table->timestamp('CreatedAt')->nullable();
            $table->timestamp('UpdatedAt')->nullable();
        });

        Schema::create('patient_test_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_header_id');
            $table->unsignedBigInteger('location_id')->nullable();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role');
            $table->string('action');
            $table->string('previous_status');
            $table->string('new_status');
            $table->text('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('system_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('role')->nullable();
            $table->string('action');
            $table->string('entity_type')->nullable();
            $table->string('entity_id')->nullable();
            $table->text('details')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });

        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_type')->nullable();
            $table->string('name')->nullable();
            $table->string('url')->nullable();
            $table->integer('order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_image')->default(false);
            $table->boolean('is_cover')->default(false);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_11_30_000001_create_notifications_table.php');
        $migration->up();
    }

    protected function seedData(): void
    {
        $this->location1 = Location::create(['name' => 'Clinic Alpha', 'code' => 'ALPHA', 'is_active' => true]);
        $this->location2 = Location::create(['name' => 'Clinic Beta', 'code' => 'BETA', 'is_active' => true]);

        $type = DeviceType::create(['name' => 'HealGen D600', 'is_active' => true]);
        $this->device1 = Device::create([
            'location_id' => $this->location1->id,
            'device_type_id' => $type->id,
            'name' => 'D600 Alpha',
            'device_code' => 'D600-A1',
            'is_active' => true,
        ]);

        $this->adminUser = $this->makeUser('Sys', 'Admin', 'Administrator', 'admin@review.test');
        $this->expertUser = $this->makeUser('Dr', 'Expert', 'Expert', 'expert@review.test');
        $this->inspectorUser = $this->makeUser('Insp', 'Alpha', 'Inspector', 'insp@review.test');
        $this->employeeUser = $this->makeUser('Emp', 'Alpha', 'Employee', 'emp@review.test');

        LocationInspector::create([
            'location_id' => $this->location1->id,
            'user_id' => $this->inspectorUser->id,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        DeviceUser::create([
            'device_id' => $this->device1->id,
            'user_id' => $this->employeeUser->id,
            'is_active' => true,
        ]);
    }

    protected function makeUser(string $first, string $last, string $role, string $email): User
    {
        $admin = Admin::create(['first_name' => $first, 'last_name' => $last, 'role' => $role]);

        return User::create([
            'reference_id' => $admin->id,
            'reference_type' => Admin::class,
            'email' => $email,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
    }

    protected function createTestWithAttachment(string $status = 'Imported', string $source = 'excel'): PatientHeader
    {
        $header = PatientHeader::create([
            'TestOperator' => 'Operator 1',
            'DeviceId' => $this->device1->id,
            'DeviceCode' => $this->device1->device_code,
            'PatientId' => 'PAT-500',
            'DonorId' => 'DON-500',
            'CollectionSite' => 'Alpha Ward',
            'CupLotNumber' => 'CUP-99',
            'DateTime' => now(),
            'IngestionSource' => $source,
            'Status' => $status,
            'FileHash' => hash('sha256', uniqid('', true)),
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'COC',
            'SoftwareResult' => 'Negative',
            'VisualResult' => 'Negative',
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'THC',
            'SoftwareResult' => 'Positive',
            'VisualResult' => 'Positive',
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        File::create([
            'reference_id' => $header->Id,
            'reference_type' => PatientHeader::class,
            'name' => 'sample-report.pdf',
            'url' => 'patient_tests/sample-report.pdf',
            'is_image' => false,
            'description' => 'application/pdf',
        ]);

        return $header;
    }

    protected function createNotificationForTest(User $recipient, PatientHeader $test): AppNotification
    {
        $uuid = (string) Str::uuid();
        $payload = new NotificationPayload(
            type: 'test.imported',
            category: 'tests',
            title: 'Test Ready',
            message: "Test #{$test->Id} is ready.",
            priority: 'high',
            action: [
                'type' => 'navigate',
                'route' => 'notifications.review',
                'parameters' => ['notification' => $uuid],
            ],
            data: ['patient_header_id' => $test->Id]
        );

        $notification = new GenericHealGenNotification($payload);
        $notification->id = $uuid;
        $recipient->notify($notification);

        return AppNotification::findOrFail($uuid);
    }

    public function test_expert_opens_notification_sees_results_attachment_and_executes_confirm_end_to_end(): void
    {
        Queue::fake([SendPatientToHISJob::class]);
        $test = $this->createTestWithAttachment('Imported');
        TestImportedEvent::dispatch($test);

        /** @var AppNotification $notif */
        $notif = $this->expertUser->notifications()->firstOrFail();

        // 1. Open dedicated page in Arabic locale too
        $this->actingAs($this->expertUser)
            ->get("/ar/notifications/{$notif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'actionable')
                ->where('patient.id', $test->Id)
                ->has('patient.tests', 2)
                ->where('patient.tests.0.softwareResult', 'Negative')
                ->where('patient.tests.1.visualResult', 'Positive')
                ->where('patient.attachment.name', 'sample-report.pdf')
                ->where('availableActions.canExpertConfirm', true)
                ->where('availableActions.canExpertReject', true)
                ->where('availableActions.canExpertReview', true)
                ->where('availableActions.canInspectorForward', false)
                ->where('availableActions.canManageAttachment', false)
                ->where('unreadCount', 0)
            );

        // Opening notification marked read but did NOT alter test status
        $this->assertNotNull($notif->fresh()->read_at);
        $this->assertSame('Imported', $test->fresh()->Status);

        // 2. Expert review audit recorded without changing status
        $this->actingAs($this->expertUser)
            ->postJson("/supervisor/tests/{$test->Id}/review")
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->assertSame('Imported', $test->fresh()->Status);

        // 3. Expert confirms via existing workflow endpoint
        $this->actingAs($this->expertUser)
            ->postJson("/supervisor/tests/{$test->Id}/confirm", ['note' => 'Clinical check passed'])
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertSame('Confirmed', $test->fresh()->Status);
        Queue::assertPushed(SendPatientToHISJob::class);

        // 4. Re-opening notification now reflects finalized read-only state
        $this->actingAs($this->expertUser)
            ->get("/en/notifications/{$notif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'already_decided')
                ->where('patient.status', 'Confirmed')
                ->where('availableActions.canExpertConfirm', false)
                ->where('availableActions.canExpertReject', false)
            );
    }

    public function test_expert_rejection_notifies_employee_and_employee_review_page_is_read_only(): void
    {
        $test = $this->createTestWithAttachment('Imported', 'excel');
        SupervisorService::rejectTest($test, $this->expertUser, 'Specimen mismatch');

        /** @var AppNotification $empNotif */
        $empNotif = $this->employeeUser->notifications()->firstOrFail();

        $this->actingAs($this->employeeUser)
            ->get("/en/notifications/{$empNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'already_decided')
                ->where('patient.status', 'Supervisor Rejected')
                ->where('patient.confirmedBy.reason', 'Specimen mismatch')
                ->where('availableActions.canExpertConfirm', false)
                ->where('availableActions.canExpertReject', false)
                ->where('availableActions.canInspectorForward', false)
                ->where('availableActions.canInspectorRetest', false)
                ->where('availableActions.canManageAttachment', true)
            );

        // Employee cannot bypass authorization to call confirm/reject/accept endpoints
        $this->actingAs($this->employeeUser)
            ->postJson("/supervisor/tests/{$test->Id}/confirm")
            ->assertStatus(403);
        $this->actingAs($this->employeeUser)
            ->postJson("/inspector/tests/{$test->Id}/accept")
            ->assertStatus(403);

        // Unassigning employee from device revokes access to their own existing notification's test -> 403
        DeviceUser::where('user_id', $this->employeeUser->id)->update(['is_active' => false]);
        $this->actingAs($this->employeeUser)
            ->get("/en/notifications/{$empNotif->id}")
            ->assertStatus(403);
    }

    public function test_employee_cannot_manage_attachment_on_pdf_ingested_test_review_page(): void
    {
        $pdfTest = $this->createTestWithAttachment('Imported', 'pdf');
        $empNotif = $this->createNotificationForTest($this->employeeUser, $pdfTest);

        $this->actingAs($this->employeeUser)
            ->get("/en/notifications/{$empNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'read_only')
                ->where('availableActions.canManageAttachment', false)
            );
    }

    public function test_inspector_forwards_test_and_notification_transitions_to_already_decided(): void
    {
        $test = $this->createTestWithAttachment('Imported');
        TestImportedEvent::dispatch($test);

        /** @var AppNotification $inspNotif */
        $inspNotif = $this->inspectorUser->notifications()->firstOrFail();

        $this->actingAs($this->inspectorUser)
            ->get("/en/notifications/{$inspNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'actionable')
                ->where('availableActions.canInspectorForward', true)
                ->where('availableActions.canInspectorRetest', true)
                ->where('availableActions.canExpertConfirm', false)
            );

        // Inspector cannot call Expert confirm endpoint
        $this->actingAs($this->inspectorUser)
            ->postJson("/supervisor/tests/{$test->Id}/confirm")
            ->assertStatus(403);

        // Inspector forwards via existing endpoint
        InspectorService::acceptTest($test, $this->inspectorUser);

        // Inspector re-opening notification now sees already_decided
        $this->actingAs($this->inspectorUser)
            ->get("/en/notifications/{$inspNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'already_decided')
                ->where('availableActions.canInspectorForward', false)
                ->where('availableActions.canInspectorRetest', false)
            );
    }

    public function test_administrator_sees_both_stage_capabilities_on_imported_test_and_cannot_open_foreign_notification(): void
    {
        $test = $this->createTestWithAttachment('Imported');
        $adminNotif = $this->createNotificationForTest($this->adminUser, $test);
        $empNotif = $this->createNotificationForTest($this->employeeUser, $test);

        $this->actingAs($this->adminUser)
            ->get("/en/notifications/{$adminNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'actionable')
                ->where('availableActions.canExpertConfirm', true)
                ->where('availableActions.canExpertReject', true)
                ->where('availableActions.canInspectorForward', true)
                ->where('availableActions.canInspectorRetest', true)
                ->where('availableActions.canManageAttachment', false)
            );

        // Admin cannot access employee's notification
        $this->actingAs($this->adminUser)
            ->get("/en/notifications/{$empNotif->id}")
            ->assertStatus(404);
    }
}
