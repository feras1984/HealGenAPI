<?php

namespace Tests\Feature\Notifications;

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

class NotificationSecurityAndRegressionTest extends TestCase
{
    protected Location $loc1;
    protected Location $loc2;
    protected Device $dev1;
    protected Device $dev2;
    protected User $admin;
    protected User $expert;
    protected User $inspector1;
    protected User $inspector2;
    protected User $employee1;
    protected User $employee2;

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
        $this->loc1 = Location::create(['name' => 'Central Lab', 'code' => 'L1', 'is_active' => true]);
        $this->loc2 = Location::create(['name' => 'East Lab', 'code' => 'L2', 'is_active' => true]);
        $type = DeviceType::create(['name' => 'HealGen D600', 'is_active' => true]);

        $this->dev1 = Device::create([
            'location_id' => $this->loc1->id,
            'device_type_id' => $type->id,
            'name' => 'D600 Central',
            'device_code' => 'D600-C1',
            'is_active' => true,
        ]);

        $this->dev2 = Device::create([
            'location_id' => $this->loc2->id,
            'device_type_id' => $type->id,
            'name' => 'D600 East',
            'device_code' => 'D600-E1',
            'is_active' => true,
        ]);

        $this->admin = $this->makeUser('Sys', 'Admin', 'Administrator', 'w6-admin@test.local');
        $this->expert = $this->makeUser('Dr', 'Expert', 'Expert', 'w6-expert@test.local');
        $this->inspector1 = $this->makeUser('Insp', 'One', 'Inspector', 'w6-insp1@test.local');
        $this->inspector2 = $this->makeUser('Insp', 'Two', 'Inspector', 'w6-insp2@test.local');
        $this->employee1 = $this->makeUser('Emp', 'One', 'Employee', 'w6-emp1@test.local');
        $this->employee2 = $this->makeUser('Emp', 'Two', 'Employee', 'w6-emp2@test.local');

        LocationInspector::create(['location_id' => $this->loc1->id, 'user_id' => $this->inspector1->id, 'is_active' => true]);
        LocationInspector::create(['location_id' => $this->loc2->id, 'user_id' => $this->inspector2->id, 'is_active' => true]);
        DeviceUser::create(['device_id' => $this->dev1->id, 'user_id' => $this->employee1->id, 'is_active' => true]);
        DeviceUser::create(['device_id' => $this->dev2->id, 'user_id' => $this->employee2->id, 'is_active' => true]);

        DB::table('drugs')->insert([
            ['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Cannabinoid', 'code' => 'THC', 'cut_off' => 50, 'created_at' => now(), 'updated_at' => now()],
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

    public function test_full_end_to_end_pdf_import_to_inspector_forward_to_expert_confirm_to_employee_review_with_built_vite_manifest(): void
    {
        Storage::fake('public');
        Queue::fake([SendPatientToHISJob::class]);

        $pdfBytes = "%PDF-1.4\n%HealGen Wave6 Test Report\n%%EOF";
        $pdfHash = hash('sha256', $pdfBytes);
        $pdfFile = UploadedFile::fake()->createWithContent('w6-report.pdf', $pdfBytes);

        // 1. Device imports PDF test at Central Lab (loc1 / dev1)
        $import = (new DeviceImportService())->import([
            'ingestion_source' => 'pdf',
            'file_name' => 'w6-report.pdf',
            'file_hash' => $pdfHash,
            'patient' => [
                'test_operator' => 'Op Central',
                'patient_id' => 'PAT-W6-01',
                'donor_id' => 'DON-W6-01',
                'collection_site' => 'Central Ward',
                'cup_lot_number' => 'LOT-W6',
                'date_time' => now()->toDateTimeString(),
            ],
            'tests' => [
                ['substance' => 'THC', 'software_result' => 'Negative', 'visual_result' => 'Negative'],
                ['substance' => 'AMP', 'software_result' => 'Negative', 'visual_result' => 'Negative'],
            ],
        ], $this->dev1->id, $this->dev1->device_code, $pdfFile);

        $testId = $import['patient_header_id'];

        // 2. Inspector 1 receives notification; Inspector 2 (different location) does NOT
        /** @var AppNotification $insp1Notif */
        $insp1Notif = $this->inspector1->notifications()->firstOrFail();
        $this->assertSame(0, $this->inspector2->notifications()->count());

        // 3. Inspector 1 opens dedicated review page (using REAL Vite manifest — no withoutVite!)
        $this->actingAs($this->inspector1)
            ->get("/en/notifications/{$insp1Notif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'actionable')
                ->where('patient.id', $testId)
                ->where('patient.ingestionSource', 'pdf')
                ->where('patient.attachment.name', 'w6-report.pdf')
                ->where('availableActions.canInspectorForward', true)
                ->where('availableActions.canInspectorRetest', true)
            );

        // Inspector 1 can preview & download the PDF; Inspector 2 (wrong location) receives 403
        $this->actingAs($this->inspector1)->get("/tests/{$testId}/file/view")->assertOk();
        $this->actingAs($this->inspector1)->get("/tests/{$testId}/file/download")->assertOk();
        $this->actingAs($this->inspector2)->get("/tests/{$testId}/file/view")->assertStatus(403);
        $this->actingAs($this->employee2)->get("/tests/{$testId}/file/view")->assertStatus(403);

        // 4. Inspector 1 forwards test -> notifies Expert
        $this->actingAs($this->inspector1)
            ->postJson("/inspector/tests/{$testId}/accept")
            ->assertOk();

        /** @var AppNotification $expertFwdNotif */
        $expertFwdNotif = $this->expert->notifications()
            ->where('data->type', 'test.inspector_forwarded')
            ->firstOrFail();

        // 5. Expert opens forwarded notification -> records review -> confirms
        $this->actingAs($this->expert)
            ->get("/en/notifications/{$expertFwdNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'actionable')
                ->where('patient.status', 'Inspector Accepted')
                ->where('availableActions.canExpertConfirm', true)
                ->where('availableActions.canExpertReject', true)
            );

        $this->actingAs($this->expert)->postJson("/supervisor/tests/{$testId}/review")->assertOk();
        $this->actingAs($this->expert)
            ->postJson("/supervisor/tests/{$testId}/confirm", ['note' => 'Approved after full review'])
            ->assertOk();

        Queue::assertPushed(SendPatientToHISJob::class);

        // 6. Employee 1 receives confirmation notification; Employee 2 does NOT
        /** @var AppNotification $emp1Notif */
        $emp1Notif = $this->employee1->notifications()
            ->where('data->type', 'test.expert_confirmed')
            ->firstOrFail();
        $this->assertSame(0, $this->employee2->notifications()->count());

        // Employee 1 opens confirmation notification and sees complete audit history
        $this->actingAs($this->employee1)
            ->get("/en/notifications/{$emp1Notif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'already_decided')
                ->where('patient.status', 'Confirmed')
                ->where('patient.confirmedBy.reason', 'Approved after full review')
                ->where('availableActions.canManageAttachment', false)
                ->where('availableActions.canExpertConfirm', false)
                ->has('patient.history', 5) // submission + pdf file + INSPECTOR_ACCEPT + EXPERT_REVIEW + EXPERT_CONFIRM
            );
    }

    public function test_concurrent_direct_expert_confirm_makes_inspector_notification_stale_and_rejects_replay_with_409(): void
    {
        Queue::fake([SendPatientToHISJob::class]);

        $import = (new DeviceImportService())->import([
            'file_name' => 'race.xlsx',
            'file_hash' => hash('sha256', 'race-import'),
            'patient' => [
                'test_operator' => 'Op 1',
                'patient_id' => 'PAT-RACE',
                'donor_id' => 'DON-RACE',
                'collection_site' => 'Central',
                'cup_lot_number' => 'L1',
                'date_time' => now()->toDateTimeString(),
            ],
            'tests' => [
                ['substance' => 'THC', 'software_result' => 'Negative', 'visual_result' => 'Negative'],
            ],
        ], $this->dev1->id, $this->dev1->device_code);

        $testId = $import['patient_header_id'];
        $inspNotif = $this->inspector1->notifications()->firstOrFail();

        // Expert confirms directly first
        $this->actingAs($this->expert)
            ->postJson("/supervisor/tests/{$testId}/confirm")
            ->assertOk();

        // Inspector opens their stale notification -> sees already_decided, zero buttons
        $this->actingAs($this->inspector1)
            ->get("/en/notifications/{$inspNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview')
                ->where('testState', 'already_decided')
                ->where('availableActions.canInspectorForward', false)
                ->where('availableActions.canInspectorRetest', false)
            );

        // Direct API replay by Inspector returns 409 Conflict
        $this->actingAs($this->inspector1)
            ->postJson("/inspector/tests/{$testId}/accept")
            ->assertStatus(409);

        // Direct duplicate Expert confirm returns 409 Conflict
        $this->actingAs($this->expert)
            ->postJson("/supervisor/tests/{$testId}/confirm")
            ->assertStatus(409);
    }

    public function test_bulk_inspector_accept_and_bulk_expert_confirm_dispatch_notifications_for_each_processed_test(): void
    {
        Queue::fake([SendPatientToHISJob::class]);

        $t1 = PatientHeader::create([
            'DeviceId' => $this->dev1->id,
            'DeviceCode' => $this->dev1->device_code,
            'PatientId' => 'P-B1',
            'DonorId' => 'D-B1',
            'Status' => 'Imported',
            'FileHash' => hash('sha256', 'b1'),
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);
        $t2 = PatientHeader::create([
            'DeviceId' => $this->dev1->id,
            'DeviceCode' => $this->dev1->device_code,
            'PatientId' => 'P-B2',
            'DonorId' => 'D-B2',
            'Status' => 'Imported',
            'FileHash' => hash('sha256', 'b2'),
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        // Bulk Inspector Accept -> Expert gets 2 forwarded notifications
        $this->actingAs($this->inspector1)
            ->postJson('/inspector/tests/bulk-accept', ['ids' => [$t1->Id, $t2->Id]])
            ->assertOk();

        $this->assertSame(
            2,
            $this->expert->notifications()->where('data->type', 'test.inspector_forwarded')->count()
        );

        // Bulk Expert Confirm -> Employee 1 and Inspector 1 each get 2 confirmed notifications
        $this->actingAs($this->expert)
            ->postJson('/supervisor/tests/bulk-confirm', ['ids' => [$t1->Id, $t2->Id]])
            ->assertOk();

        $this->assertSame(
            2,
            $this->employee1->notifications()->where('data->type', 'test.expert_confirmed')->count()
        );
        $this->assertSame(
            2,
            $this->inspector1->notifications()->where('data->type', 'test.expert_confirmed')->count()
        );
    }

    public function test_unauthenticated_direct_url_and_api_requests_are_blocked(): void
    {
        $fakeUuid = '11111111-2222-4333-8444-555555555555';

        $this->get("/en/notifications/{$fakeUuid}")->assertRedirect('/en/login');
        $this->get("/ar/notifications/{$fakeUuid}")->assertRedirect('/ar/login');
        $this->get("/notifications/{$fakeUuid}")->assertRedirect('/en/login');
        $this->getJson('/notifications')->assertStatus(401);
        $this->getJson('/notifications/unread-count')->assertStatus(401);
        $this->patchJson("/notifications/{$fakeUuid}/read")->assertStatus(401);
        $this->deleteJson("/notifications/{$fakeUuid}")->assertStatus(401);
    }
}
