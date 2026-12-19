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
use App\Models\Location;
use App\Models\LocationInspector;
use App\Models\PatientHeader;
use App\Models\PatientTest;
use App\Models\User;
use App\Services\DeviceImportService\DeviceImportService;
use App\Services\NotificationService\NotificationDispatcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationWorkflowDeliveryTest extends TestCase
{
    protected Location $location1;
    protected Location $location2;
    protected Device $device1;
    protected Device $device2;
    protected Device $inactiveDevice;
    protected User $adminUser;
    protected User $expertUser;
    protected User $inspectorLoc1;
    protected User $inspectorLoc2;
    protected User $employeeDev1;
    protected User $employeeDev2;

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
            $table->timestamp('last_seen_at')->nullable();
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
        $this->location1 = Location::create(['name' => 'North Clinic', 'code' => 'LOC-1', 'is_active' => true]);
        $this->location2 = Location::create(['name' => 'South Clinic', 'code' => 'LOC-2', 'is_active' => true]);

        $type = DeviceType::create(['name' => 'HealGen D600', 'is_active' => true]);

        $this->device1 = Device::create([
            'location_id' => $this->location1->id,
            'device_type_id' => $type->id,
            'name' => 'D600 North',
            'device_code' => 'DEV-N1',
            'is_active' => true,
        ]);

        $this->device2 = Device::create([
            'location_id' => $this->location2->id,
            'device_type_id' => $type->id,
            'name' => 'D600 South',
            'device_code' => 'DEV-S1',
            'is_active' => true,
        ]);

        $this->inactiveDevice = Device::create([
            'location_id' => $this->location1->id,
            'device_type_id' => $type->id,
            'name' => 'D600 Inactive',
            'device_code' => 'DEV-OFF',
            'is_active' => false,
        ]);

        $this->adminUser = $this->makeUser('System', 'Admin', 'Administrator', 'admin@healgen.test');
        $this->expertUser = $this->makeUser('Dr', 'Expert', 'Expert', 'expert@healgen.test');
        $this->inspectorLoc1 = $this->makeUser('North', 'Inspector', 'Inspector', 'insp1@healgen.test');
        $this->inspectorLoc2 = $this->makeUser('South', 'Inspector', 'Inspector', 'insp2@healgen.test');
        $this->employeeDev1 = $this->makeUser('North', 'Employee', 'Employee', 'emp1@healgen.test');
        $this->employeeDev2 = $this->makeUser('South', 'Employee', 'Employee', 'emp2@healgen.test');

        LocationInspector::create([
            'location_id' => $this->location1->id,
            'user_id' => $this->inspectorLoc1->id,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        LocationInspector::create([
            'location_id' => $this->location2->id,
            'user_id' => $this->inspectorLoc2->id,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        DeviceUser::create([
            'device_id' => $this->device1->id,
            'user_id' => $this->employeeDev1->id,
            'is_active' => true,
        ]);

        DB::table('drugs')->insert([
            ['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Cannabinoid', 'code' => 'THC', 'cut_off' => 50, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DeviceUser::create([
            'device_id' => $this->device2->id,
            'user_id' => $this->employeeDev2->id,
            'is_active' => true,
        ]);
    }

    protected function makeUser(string $first, string $last, string $role, string $email): User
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
            'is_active' => true,
        ]);
    }

    protected function createTestHeader(Device $device, string $status = 'Imported'): PatientHeader
    {
        $header = PatientHeader::create([
            'TestOperator' => 'Operator A',
            'DeviceId' => $device->id,
            'DeviceCode' => $device->device_code,
            'PatientId' => 'PAT-' . rand(1000, 9999),
            'DonorId' => 'DON-' . rand(1000, 9999),
            'CollectionSite' => 'Site A',
            'CupLotNumber' => 'LOT-1',
            'DateTime' => now(),
            'IngestionSource' => 'excel',
            'Status' => $status,
            'FileHash' => hash('sha256', uniqid('', true)),
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'THC',
            'SoftwareResult' => 'Negative',
            'VisualResult' => 'Negative',
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        return $header;
    }

    public function test_device_import_notifies_location_inspector_and_experts_and_blocks_notify_admins(): void
    {
        $service = new DeviceImportService();

        $hash1 = hash('sha256', 'active-import-1');
        $result = $service->import([
            'file_name' => 'test1.xlsx',
            'file_hash' => $hash1,
            'patient' => [
                'test_operator' => 'Op 1',
                'patient_id' => 'P-100',
                'donor_id' => 'D-100',
                'collection_site' => 'North',
                'cup_lot_number' => 'L1',
                'date_time' => now()->toDateTimeString(),
            ],
            'tests' => [
                ['substance' => 'AMP', 'software_result' => 'Negative', 'visual_result' => 'Negative'],
            ],
        ], $this->device1->id, $this->device1->device_code);

        $this->assertFalse($result['duplicate']);
        $this->assertSame(1, $this->inspectorLoc1->notifications()->count());
        $this->assertSame(1, $this->expertUser->notifications()->count());
        // Inspector at location 2 and employees must NOT receive location 1 import notification
        $this->assertSame(0, $this->inspectorLoc2->notifications()->count());
        $this->assertSame(0, $this->employeeDev1->notifications()->count());

        // Duplicate import produces zero duplicate notifications
        $dupResult = $service->import([
            'file_name' => 'test1.xlsx',
            'file_hash' => $hash1,
            'patient' => [
                'test_operator' => 'Op 1',
                'patient_id' => 'P-100',
                'donor_id' => 'D-100',
                'collection_site' => 'North',
                'cup_lot_number' => 'L1',
                'date_time' => now()->toDateTimeString(),
            ],
            'tests' => [
                ['substance' => 'AMP', 'software_result' => 'Negative', 'visual_result' => 'Negative'],
            ],
        ], $this->device1->id, $this->device1->device_code);

        $this->assertTrue($dupResult['duplicate']);
        $this->assertSame(1, $this->inspectorLoc1->notifications()->count());
        $this->assertSame(1, $this->expertUser->notifications()->count());

        // Blocked import from inactive device notifies Admin only
        $service->import([
            'file_name' => 'blocked.xlsx',
            'file_hash' => hash('sha256', 'blocked-import'),
            'patient' => [
                'test_operator' => 'Op 1',
                'patient_id' => 'P-101',
                'donor_id' => 'D-101',
                'collection_site' => 'North',
                'cup_lot_number' => 'L1',
                'date_time' => now()->toDateTimeString(),
            ],
            'tests' => [
                ['substance' => 'AMP', 'software_result' => 'Negative', 'visual_result' => 'Negative'],
            ],
        ], $this->inactiveDevice->id, $this->inactiveDevice->device_code);

        $this->assertSame(1, $this->adminUser->notifications()->count());
        $this->assertSame('test.blocked', $this->adminUser->notifications()->first()->data['type']);
    }

    public function test_inspector_forward_and_retest_deliver_role_and_device_scoped_notifications(): void
    {
        $testForForward = $this->createTestHeader($this->device1, 'Imported');
        InspectorService::acceptTest($testForForward, $this->inspectorLoc1);

        $this->assertSame(1, $this->expertUser->notifications()->count());
        $forwardedNotif = $this->expertUser->notifications()->first();
        $this->assertSame('test.inspector_forwarded', $forwardedNotif->data['type']);
        $this->assertSame($testForForward->Id, $forwardedNotif->getPatientHeaderId());

        // Inspector retest notifies only assigned device employee (employeeDev1), not employeeDev2
        $testForRetest = $this->createTestHeader($this->device1, 'Imported');
        InspectorService::rejectTest($testForRetest, $this->inspectorLoc1, 'Sample blurred');

        $this->assertSame(1, $this->employeeDev1->notifications()->count());
        $this->assertSame(0, $this->employeeDev2->notifications()->count());
        $this->assertSame('test.inspector_retest', $this->employeeDev1->notifications()->first()->data['type']);
        $this->assertSame('urgent', $this->employeeDev1->notifications()->first()->data['priority']);
    }

    public function test_expert_confirm_and_reject_notify_device_employee_and_active_location_inspector_only(): void
    {
        Queue::fake([SendPatientToHISJob::class]);

        // Test forwarded by inspectorLoc1 then confirmed by expertUser
        $test1 = $this->createTestHeader($this->device1, 'Imported');
        InspectorService::acceptTest($test1, $this->inspectorLoc1);
        SupervisorService::confirmTest($test1, $this->expertUser, 'Verified');

        $this->assertSame(1, $this->employeeDev1->notifications()->count());
        $this->assertSame('test.expert_confirmed', $this->employeeDev1->notifications()->first()->data['type']);
        $this->assertSame(1, $this->inspectorLoc1->notifications()->count());
        $this->assertSame('test.expert_confirmed', $this->inspectorLoc1->notifications()->first()->data['type']);
        $this->assertSame(0, $this->employeeDev2->notifications()->count());

        // Now transfer inspectorLoc1 to location2 BEFORE Expert rejects test2 -> transferred inspector must NOT be notified!
        $test2 = $this->createTestHeader($this->device1, 'Imported');
        InspectorService::acceptTest($test2, $this->inspectorLoc1);

        LocationInspector::where('user_id', $this->inspectorLoc1->id)->update(['is_active' => false]);
        LocationInspector::create([
            'location_id' => $this->location2->id,
            'user_id' => $this->inspectorLoc1->id,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        SupervisorService::rejectTest($test2, $this->expertUser, 'Invalid cup lot');

        // employeeDev1 gets the rejection notification
        $this->assertSame(2, $this->employeeDev1->notifications()->count());
        $this->assertSame('test.expert_rejected', $this->employeeDev1->notifications()->latest('created_at')->first()->data['type']);
        // inspectorLoc1 remains at 1 notification (did NOT receive rejection for old location1)
        $this->assertSame(1, $this->inspectorLoc1->notifications()->count());
    }

    public function test_employee_file_upload_notifies_pending_reviewers(): void
    {
        Storage::fake('public');
        $test = $this->createTestHeader($this->device1, 'Imported');

        $pdf = UploadedFile::fake()->create('report.pdf', 100, 'application/pdf');
        $this->actingAs($this->employeeDev1)
            ->post("/tests/{$test->Id}/file", ['file' => $pdf])
            ->assertStatus(201);

        $this->assertSame(1, $this->inspectorLoc1->notifications()->count());
        $this->assertSame(1, $this->expertUser->notifications()->count());
        $this->assertSame(0, $this->inspectorLoc2->notifications()->count());
        $this->assertSame(0, $this->employeeDev1->notifications()->count());
        $this->assertSame('test.file_uploaded', $this->expertUser->notifications()->first()->data['type']);
    }

    public function test_his_dispatch_failure_notifies_admins_and_confirming_expert(): void
    {
        Queue::fake([SendPatientToHISJob::class]);
        $test = $this->createTestHeader($this->device1, 'Imported');
        SupervisorService::confirmTest($test, $this->expertUser);

        // Simulate permanent job failure
        $job = new SendPatientToHISJob($test->Id);
        $job->failed(new \RuntimeException('HIS timeout'));

        $this->assertSame('FailedToSend', $test->fresh()->Status);
        $this->assertSame(1, $this->adminUser->notifications()->count());
        $this->assertSame('test.his_failed', $this->adminUser->notifications()->first()->data['type']);
        $this->assertSame(1, $this->expertUser->notifications()->where('data->type', 'test.his_failed')->count());
    }

    public function test_idempotency_suppresses_duplicate_dispatch_and_rollback_prevents_persistence(): void
    {
        $test = $this->createTestHeader($this->device1, 'Imported');

        // Repeated dispatch of the exact same event produces only 1 notification per recipient
        TestImportedEvent::dispatch($test);
        TestImportedEvent::dispatch($test);

        $this->assertSame(1, $this->inspectorLoc1->notifications()->count());
        $this->assertSame(1, $this->expertUser->notifications()->count());

        // Transaction rollback must not persist notifications
        $test2 = $this->createTestHeader($this->device1, 'Imported');
        try {
            DB::transaction(function () use ($test2) {
                TestImportedEvent::dispatch($test2);
                throw new \RuntimeException('Force rollback');
            });
        } catch (\RuntimeException) {
            // Expected rollback
        }

        // Counts remain unchanged at 1 each
        $this->assertSame(1, $this->inspectorLoc1->notifications()->count());
        $this->assertSame(1, $this->expertUser->notifications()->count());
    }

    public function test_dedicated_review_route_marks_read_without_altering_status_and_enforces_live_authorization(): void
    {
        $test = $this->createTestHeader($this->device1, 'Imported');
        TestImportedEvent::dispatch($test);

        /** @var AppNotification $inspectorNotif */
        $inspectorNotif = $this->inspectorLoc1->notifications()->firstOrFail();
        $this->assertNull($inspectorNotif->read_at);

        // Bare route redirects to localized route
        $this->actingAs($this->inspectorLoc1)
            ->get("/notifications/{$inspectorNotif->id}")
            ->assertRedirect("/en/notifications/{$inspectorNotif->id}");

        // Opening dedicated review page succeeds, marks read, does NOT mutate test status, computes Inspector actions
        $this->actingAs($this->inspectorLoc1)
            ->get("/en/notifications/{$inspectorNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview', false)
                ->where('testState', 'actionable')
                ->where('patient.id', $test->Id)
                ->where('availableActions.canInspectorForward', true)
                ->where('availableActions.canInspectorRetest', true)
                ->where('availableActions.canExpertConfirm', false)
                ->where('availableActions.canExpertReject', false)
                ->where('unreadCount', 0)
            );

        $this->assertNotNull($inspectorNotif->fresh()->read_at);
        $this->assertSame('Imported', $test->fresh()->Status);

        // Foreign user (even Administrator!) cannot open inspectorLoc1's notification -> 404
        $this->actingAs($this->adminUser)
            ->get("/en/notifications/{$inspectorNotif->id}")
            ->assertStatus(404);

        // Transfer inspectorLoc1 away from location1 -> opening their OWN previous notification is now 403!
        LocationInspector::where('user_id', $this->inspectorLoc1->id)->update(['is_active' => false]);
        LocationInspector::create([
            'location_id' => $this->location2->id,
            'user_id' => $this->inspectorLoc1->id,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        $this->actingAs($this->inspectorLoc1)
            ->get("/en/notifications/{$inspectorNotif->id}")
            ->assertStatus(403);
    }

    public function test_dedicated_review_route_handles_already_decided_and_deleted_tests_gracefully(): void
    {
        Queue::fake([SendPatientToHISJob::class]);

        $test = $this->createTestHeader($this->device1, 'Imported');
        TestImportedEvent::dispatch($test);

        /** @var AppNotification $expertNotif */
        $expertNotif = $this->expertUser->notifications()->firstOrFail();

        // Confirm the test before Expert opens the earlier 'test.imported' notification
        SupervisorService::confirmTest($test, $this->expertUser);

        $this->actingAs($this->expertUser)
            ->get("/en/notifications/{$expertNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview', false)
                ->where('testState', 'already_decided')
                ->where('availableActions.canExpertConfirm', false)
                ->where('availableActions.canExpertReject', false)
            );

        // Delete the test record -> opening notification renders graceful 'unavailable' state (no 500)
        $test->delete();

        $this->actingAs($this->expertUser)
            ->get("/en/notifications/{$expertNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview', false)
                ->where('testState', 'unavailable')
                ->where('patient', null)
            );
    }
}
