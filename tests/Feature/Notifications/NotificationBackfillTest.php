<?php

namespace Tests\Feature\Notifications;

use App\Events\Test\TestImportedEvent;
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
use App\Models\PatientTestAction;
use App\Models\User;
use App\Services\NotificationService\NotificationBackfillService;
use App\Services\NotificationService\NotificationDispatcher;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationBackfillTest extends TestCase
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
    protected User $inactiveInspector;
    protected User $transferredInspector;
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
        $this->inactiveInspector = $this->makeUser('Inactive', 'Inspector', 'Inspector', 'inactive-insp@healgen.test', false);
        $this->transferredInspector = $this->makeUser('Transferred', 'Inspector', 'Inspector', 'transferred-insp@healgen.test');
        $this->employeeDev1 = $this->makeUser('North', 'Employee', 'Employee', 'emp1@healgen.test');
        $this->employeeDev2 = $this->makeUser('South', 'Employee', 'Employee', 'emp2@healgen.test');

        LocationInspector::create([
            'location_id' => $this->location1->id,
            'user_id' => $this->inspectorLoc1->id,
            'assigned_at' => now()->subMonths(2),
            'is_active' => true,
        ]);

        LocationInspector::create([
            'location_id' => $this->location2->id,
            'user_id' => $this->inspectorLoc2->id,
            'assigned_at' => now()->subMonths(2),
            'is_active' => true,
        ]);

        // Inactive user assigned to location1 must never receive notifications
        LocationInspector::create([
            'location_id' => $this->location1->id,
            'user_id' => $this->inactiveInspector->id,
            'assigned_at' => now()->subMonths(2),
            'is_active' => true,
        ]);

        // Transferred inspector: previously at location1 (inactive), now active at location2
        LocationInspector::create([
            'location_id' => $this->location1->id,
            'user_id' => $this->transferredInspector->id,
            'assigned_at' => now()->subMonths(3),
            'unassigned_at' => now()->subMonth(),
            'is_active' => false,
        ]);
        LocationInspector::create([
            'location_id' => $this->location2->id,
            'user_id' => $this->transferredInspector->id,
            'assigned_at' => now()->subMonth(),
            'is_active' => true,
        ]);

        DeviceUser::create([
            'device_id' => $this->device1->id,
            'user_id' => $this->employeeDev1->id,
            'is_active' => true,
        ]);

        DeviceUser::create([
            'device_id' => $this->device2->id,
            'user_id' => $this->employeeDev2->id,
            'is_active' => true,
        ]);
    }

    protected function makeUser(string $first, string $last, string $role, string $email, bool $isActive = true): User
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
            'is_active' => $isActive,
        ]);
    }

    protected function createHistoricalTest(
        Device $device,
        string $status,
        ?Carbon $createdAt = null,
        ?Carbon $updatedAt = null
    ): PatientHeader {
        $created = $createdAt ?? now()->subDays(5);
        $updated = $updatedAt ?? $created;

        $header = PatientHeader::withoutTimestamps(function () use ($device, $status, $created, $updated) {
            return PatientHeader::create([
                'TestOperator' => 'Legacy Operator',
                'DeviceId' => $device->id,
                'DeviceCode' => $device->device_code,
                'PatientId' => 'PAT-' . rand(10000, 99999),
                'DonorId' => 'DON-' . rand(10000, 99999),
                'CollectionSite' => 'North Clinic',
                'CupLotNumber' => 'LOT-OLD',
                'DateTime' => $created,
                'IngestionSource' => 'excel',
                'Status' => $status,
                'FileHash' => hash('sha256', uniqid('', true)),
                'CreatedAt' => $created,
                'UpdatedAt' => $updated,
            ]);
        });

        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'THC',
            'SoftwareResult' => 'Negative',
            'VisualResult' => 'Negative',
            'CreatedAt' => $created,
            'UpdatedAt' => $updated,
        ]);

        return $header;
    }

    protected function createAction(
        PatientHeader $header,
        User $actor,
        string $role,
        string $action,
        string $previousStatus,
        string $newStatus,
        ?Carbon $timestamp = null,
        ?string $reason = null
    ): PatientTestAction {
        $at = $timestamp ?? now()->subDays(2);

        return PatientTestAction::withoutTimestamps(function () use (
            $header,
            $actor,
            $role,
            $action,
            $previousStatus,
            $newStatus,
            $at,
            $reason
        ) {
            $record = new PatientTestAction([
                'patient_header_id' => $header->Id,
                'location_id' => $header->device?->location_id,
                'user_id' => $actor->id,
                'role' => $role,
                'action' => $action,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'reason' => $reason,
            ]);
            $record->created_at = $at;
            $record->updated_at = $at;
            $record->save();

            return $record;
        });
    }

    public function test_dry_run_previews_exact_counts_without_inserting_rows(): void
    {
        $this->createHistoricalTest($this->device1, 'Imported');
        $this->createHistoricalTest($this->inactiveDevice, 'Blocked');
        $this->createHistoricalTest($this->device1, 'Confirmed');

        $this->artisan('notifications:backfill-tests', ['--scope' => 'pending', '--dry-run' => true])
            ->expectsOutputToContain('DRY RUN MODE')
            ->assertExitCode(0);

        $this->assertSame(0, AppNotification::query()->count());

        $serviceStats = app(NotificationBackfillService::class)->backfill([
            'scope' => 'pending',
            'dryRun' => true,
        ]);

        $this->assertTrue($serviceStats['dryRun']);
        $this->assertSame(2, $serviceStats['testsScanned']);
        $this->assertSame(2, $serviceStats['testsEligible']);
        // Imported -> inspectorLoc1 + expertUser (2); Blocked -> adminUser (1) => 3 total
        $this->assertSame(3, $serviceStats['notificationsCreated']);
        $this->assertSame(0, AppNotification::query()->count());
    }

    public function test_pending_scope_backfills_only_open_statuses_with_strict_scoping_and_zero_side_effects(): void
    {
        Queue::fake([SendPatientToHISJob::class]);

        // Pending tests (6 statuses)
        $imported = $this->createHistoricalTest($this->device1, 'Imported');
        $awaitingInsp = $this->createHistoricalTest($this->device1, 'Awaiting Inspection');

        $forwarded = $this->createHistoricalTest($this->device1, 'Inspector Accepted');
        $this->createAction($forwarded, $this->inspectorLoc1, 'Inspector', 'INSPECTOR_ACCEPT', 'Imported', 'Inspector Accepted');

        $awaitingSup = $this->createHistoricalTest($this->device1, 'Awaiting Supervisor');
        $blocked = $this->createHistoricalTest($this->inactiveDevice, 'Blocked');

        $failedHis = $this->createHistoricalTest($this->device1, 'FailedToSend');
        $this->createAction($failedHis, $this->expertUser, 'Expert', 'EXPERT_CONFIRM', 'Inspector Accepted', 'Confirmed');

        // Decided tests (4 statuses — must be skipped by --scope=pending)
        $confirmed = $this->createHistoricalTest($this->device1, 'Confirmed');
        $sentHis = $this->createHistoricalTest($this->device1, 'SentToHIS');
        $inspRej = $this->createHistoricalTest($this->device1, 'Inspector Rejected');
        $supRej = $this->createHistoricalTest($this->device1, 'Supervisor Rejected');

        $initialActionCount = DB::table('patient_test_actions')->count();
        $initialAuditCount = DB::table('system_audit_logs')->count();

        $this->artisan('notifications:backfill-tests')
            ->assertExitCode(0);

        // Inspector Loc 1 gets Imported + Awaiting Inspection (2)
        $this->assertSame(2, $this->inspectorLoc1->notifications()->count());
        $this->assertSame(
            ['test.imported', 'test.imported'],
            $this->inspectorLoc1->notifications()->get()->pluck('data.type')->all()
        );

        // Expert gets Imported (1) + Awaiting Inspection (1) + Inspector Accepted (1) + Awaiting Supervisor (1) + FailedToSend (1) = 5
        $expertTypes = $this->expertUser->notifications()->get()->pluck('data.type')->sort()->values()->all();
        $this->assertSame([
            'test.his_failed',
            'test.imported',
            'test.imported',
            'test.inspector_forwarded',
            'test.inspector_forwarded',
        ], $expertTypes);

        // Admin gets Blocked (1) + FailedToSend (1) = 2
        $adminTypes = $this->adminUser->notifications()->get()->pluck('data.type')->sort()->values()->all();
        $this->assertSame(['test.blocked', 'test.his_failed'], $adminTypes);

        // Unauthorized / out-of-scope users receive 0 notifications
        $this->assertSame(0, $this->inspectorLoc2->notifications()->count());
        $this->assertSame(0, $this->inactiveInspector->notifications()->count());
        $this->assertSame(0, $this->transferredInspector->notifications()->count());
        $this->assertSame(0, $this->employeeDev1->notifications()->count());
        $this->assertSame(0, $this->employeeDev2->notifications()->count());

        // Decided tests produced 0 notifications
        $notifiedTestIds = AppNotification::query()->get()->map(fn (AppNotification $n) => $n->getPatientHeaderId())->all();
        $this->assertNotContains($confirmed->Id, $notifiedTestIds);
        $this->assertNotContains($sentHis->Id, $notifiedTestIds);
        $this->assertNotContains($inspRej->Id, $notifiedTestIds);
        $this->assertNotContains($supRej->Id, $notifiedTestIds);

        // All backfilled notifications carry backfilled=true and unread status
        AppNotification::query()->get()->each(function (AppNotification $notification) {
            $this->assertTrue((bool) ($notification->data['data']['backfilled'] ?? false));
            $this->assertNull($notification->read_at);
        });

        // Zero side effects: statuses, actions, audit logs, and HIS queue untouched
        $this->assertSame('Imported', $imported->fresh()->Status);
        $this->assertSame('Awaiting Inspection', $awaitingInsp->fresh()->Status);
        $this->assertSame('Inspector Accepted', $forwarded->fresh()->Status);
        $this->assertSame('Awaiting Supervisor', $awaitingSup->fresh()->Status);
        $this->assertSame('Blocked', $blocked->fresh()->Status);
        $this->assertSame('FailedToSend', $failedHis->fresh()->Status);
        $this->assertSame($initialActionCount, DB::table('patient_test_actions')->count());
        $this->assertSame($initialAuditCount, DB::table('system_audit_logs')->count());
        Queue::assertNothingPushed();
    }

    public function test_all_scope_backfills_decided_and_legacy_records_and_supports_mark_decided_read(): void
    {
        // Pending test
        $pending = $this->createHistoricalTest($this->device1, 'Imported');

        // Decided with action row
        $confirmed = $this->createHistoricalTest($this->device1, 'Confirmed');
        $confirmAction = $this->createAction($confirmed, $this->expertUser, 'Expert', 'EXPERT_CONFIRM', 'Inspector Accepted', 'Confirmed');

        // Legacy decided tests with NO patient_test_actions rows
        $legacySentHis = $this->createHistoricalTest($this->device1, 'SentToHIS');
        $legacyRejected = $this->createHistoricalTest($this->device1, 'Supervisor Rejected');

        // Inspector Rejected with action row (by transferredInspector historically -> only employeeDev1 notified)
        $inspRej = $this->createHistoricalTest($this->device1, 'Inspector Rejected');
        $this->createAction($inspRej, $this->transferredInspector, 'Inspector', 'INSPECTOR_REJECT', 'Imported', 'Inspector Rejected', null, 'Blurry image');

        $this->artisan('notifications:backfill-tests', [
            '--scope' => 'all',
            '--mark-decided-read' => true,
        ])->assertExitCode(0);

        // Pending test notifications must remain UNREAD
        $pendingNotifs = AppNotification::query()->get()->filter(
            fn (AppNotification $n) => $n->getPatientHeaderId() === $pending->Id
        );
        $this->assertCount(2, $pendingNotifs);
        $pendingNotifs->each(fn (AppNotification $n) => $this->assertNull($n->read_at));

        // Decided test notifications must be marked READ
        $decidedNotifs = AppNotification::query()->get()->filter(
            fn (AppNotification $n) => $n->getPatientHeaderId() !== $pending->Id
        );
        $this->assertGreaterThan(0, $decidedNotifs->count());
        $decidedNotifs->each(fn (AppNotification $n) => $this->assertNotNull($n->read_at));

        // Employee on device1 receives: Confirmed, SentToHIS, Supervisor Rejected, Inspector Rejected (4)
        $this->assertSame(4, $this->employeeDev1->notifications()->count());
        // Employee on device2 receives 0
        $this->assertSame(0, $this->employeeDev2->notifications()->count());
        // Transferred inspector receives 0 for location1 tests
        $this->assertSame(0, $this->transferredInspector->notifications()->count());

        // Confirmed test uses exact action-qualified seed (act-{id})
        $confirmedNotif = $this->employeeDev1->notifications()->get()->first(
            fn (AppNotification $n) => $n->getPatientHeaderId() === $confirmed->Id
        );
        $this->assertNotNull($confirmedNotif);
        $this->assertSame(
            "test.expert_confirmed:{$this->employeeDev1->id}:{$confirmed->Id}:act-{$confirmAction->id}",
            $confirmedNotif->data['data']['idempotency_key'] ?? null
        );

        // Legacy SentToHIS & Supervisor Rejected without action rows use :backfill seed & fallback actor
        $legacySentNotif = $this->employeeDev1->notifications()->get()->first(
            fn (AppNotification $n) => $n->getPatientHeaderId() === $legacySentHis->Id
        );
        $this->assertNotNull($legacySentNotif);
        $this->assertSame(
            "test.expert_confirmed:{$this->employeeDev1->id}:{$legacySentHis->Id}:backfill",
            $legacySentNotif->data['data']['idempotency_key'] ?? null
        );
        $this->assertSame('Expert', $legacySentNotif->data['data']['actor_name'] ?? null);

        $legacyRejNotif = $this->employeeDev1->notifications()->get()->first(
            fn (AppNotification $n) => $n->getPatientHeaderId() === $legacyRejected->Id
        );
        $this->assertNotNull($legacyRejNotif);
        $this->assertSame('test.expert_rejected', $legacyRejNotif->data['type']);
        $this->assertStringEndsWith(':backfill', $legacyRejNotif->data['data']['idempotency_key'] ?? '');
    }

    public function test_repeated_backfill_and_live_events_produce_zero_duplicates(): void
    {
        $liveTest = $this->createHistoricalTest($this->device1, 'Imported');
        $oldTest = $this->createHistoricalTest($this->device1, 'Imported');
        $confirmed = $this->createHistoricalTest($this->device1, 'Confirmed');
        $this->createAction($confirmed, $this->inspectorLoc1, 'Inspector', 'INSPECTOR_ACCEPT', 'Imported', 'Inspector Accepted');
        $this->createAction($confirmed, $this->expertUser, 'Expert', 'EXPERT_CONFIRM', 'Inspector Accepted', 'Confirmed');

        // Live event already notified inspectorLoc1 and expertUser for $liveTest (2 notifications)
        TestImportedEvent::dispatch($liveTest);
        $this->assertSame(2, AppNotification::query()->count());

        // First backfill run across --scope=all should skip the 2 live notifications and create only missing ones
        app(NotificationDispatcher::class)->resetLifecycleCache();
        $firstRun = app(NotificationBackfillService::class)->backfill(['scope' => 'all']);

        // $oldTest -> 2 (inspectorLoc1 + expertUser); $confirmed -> 2 (employeeDev1 + inspectorLoc1) => 4 created
        $this->assertSame(4, $firstRun['notificationsCreated']);
        $this->assertSame(2, $firstRun['duplicatesSkipped']);
        $this->assertSame(6, AppNotification::query()->count());

        // Second backfill run (after lifecycle cache reset) must create 0 and skip all 6
        app(NotificationDispatcher::class)->resetLifecycleCache();
        $secondRun = app(NotificationBackfillService::class)->backfill(['scope' => 'all']);

        $this->assertSame(0, $secondRun['notificationsCreated']);
        $this->assertSame(6, $secondRun['duplicatesSkipped']);
        $this->assertSame(6, AppNotification::query()->count());
    }

    public function test_timestamp_preservation_and_no_preserve_timestamps_option(): void
    {
        $tenDaysAgo = Carbon::parse('2026-11-10 09:15:00');
        $fiveDaysAgo = Carbon::parse('2026-11-15 14:30:00');

        $imported = $this->createHistoricalTest($this->device1, 'Imported', $tenDaysAgo);
        $confirmed = $this->createHistoricalTest($this->device1, 'Confirmed', $tenDaysAgo);
        $this->createAction($confirmed, $this->expertUser, 'Expert', 'EXPERT_CONFIRM', 'Inspector Accepted', 'Confirmed', $fiveDaysAgo);

        // Default preserves original timestamps
        $this->artisan('notifications:backfill-tests', ['--scope' => 'all'])
            ->assertExitCode(0);

        $importedNotif = $this->inspectorLoc1->notifications()->get()->first(
            fn (AppNotification $n) => $n->getPatientHeaderId() === $imported->Id
        );
        $this->assertSame('2026-11-10 09:15:00', $importedNotif->created_at->format('Y-m-d H:i:s'));

        $confirmedNotif = $this->employeeDev1->notifications()->get()->first(
            fn (AppNotification $n) => $n->getPatientHeaderId() === $confirmed->Id
        );
        $this->assertSame('2026-11-15 14:30:00', $confirmedNotif->created_at->format('Y-m-d H:i:s'));

        // --no-preserve-timestamps stamps current time
        $ancient = $this->createHistoricalTest($this->device1, 'Blocked', Carbon::parse('2025-01-01 00:00:00'));
        $this->artisan('notifications:backfill-tests', [
            '--status' => ['Blocked'],
            '--no-preserve-timestamps' => true,
        ])->assertExitCode(0);

        $blockedNotif = $this->adminUser->notifications()->firstOrFail();
        $this->assertSame($ancient->Id, $blockedNotif->getPatientHeaderId());
        $this->assertTrue($blockedNotif->created_at->greaterThan(now()->subMinutes(5)));
    }

    public function test_filtering_by_since_days_status_limit_and_invalid_options(): void
    {
        $old = $this->createHistoricalTest($this->device1, 'Imported', now()->subDays(20));
        $recent = $this->createHistoricalTest($this->device1, 'Imported', now()->subDays(3));
        $blocked = $this->createHistoricalTest($this->inactiveDevice, 'Blocked', now()->subDay());

        // --days=7 should include $recent and $blocked, excluding $old
        $statsDays = app(NotificationBackfillService::class)->backfill([
            'scope' => 'pending',
            'days' => 7,
            'dryRun' => true,
        ]);
        $this->assertSame(2, $statsDays['testsScanned']);

        // --since filter
        $statsSince = app(NotificationBackfillService::class)->backfill([
            'scope' => 'pending',
            'since' => now()->subDays(5)->toDateString(),
            'dryRun' => true,
        ]);
        $this->assertSame(2, $statsSince['testsScanned']);

        // --status filter overrides --scope
        $this->artisan('notifications:backfill-tests', [
            '--status' => ['Blocked'],
        ])->assertExitCode(0);
        $this->assertSame(1, AppNotification::query()->count());
        $this->assertSame($blocked->Id, AppNotification::query()->first()->getPatientHeaderId());

        // --limit caps scanned tests
        $statsLimit = app(NotificationBackfillService::class)->backfill([
            'statuses' => ['Imported'],
            'limit' => 1,
            'dryRun' => true,
        ]);
        $this->assertSame(1, $statsLimit['testsScanned']);

        // Invalid CLI options exit with failure code 1
        $this->artisan('notifications:backfill-tests', ['--scope' => 'invalid'])
            ->assertExitCode(1);
        $this->artisan('notifications:backfill-tests', ['--status' => ['NotARealStatus']])
            ->assertExitCode(1);
        $this->artisan('notifications:backfill-tests', ['--since' => 'not-a-date'])
            ->assertExitCode(1);
        $this->artisan('notifications:backfill-tests', ['--days' => '0'])
            ->assertExitCode(1);

        // Keep $old and $recent referenced cleanly
        $this->assertNotSame($old->Id, $recent->Id);
    }

    public function test_opening_backfilled_notification_renders_dedicated_review_page_with_live_authorization(): void
    {
        $imported = $this->createHistoricalTest($this->device1, 'Imported');
        $confirmed = $this->createHistoricalTest($this->device1, 'Confirmed');
        $this->createAction($confirmed, $this->inspectorLoc1, 'Inspector', 'INSPECTOR_ACCEPT', 'Imported', 'Inspector Accepted');
        $this->createAction($confirmed, $this->expertUser, 'Expert', 'EXPERT_CONFIRM', 'Inspector Accepted', 'Confirmed');

        $this->artisan('notifications:backfill-tests', ['--scope' => 'all'])
            ->assertExitCode(0);

        /** @var AppNotification $inspectorPendingNotif */
        $inspectorPendingNotif = $this->inspectorLoc1->notifications()->get()->first(
            fn (AppNotification $n) => $n->getPatientHeaderId() === $imported->Id
        );
        $this->assertNotNull($inspectorPendingNotif);
        $this->assertNull($inspectorPendingNotif->read_at);

        // Opening backfilled pending notification renders dedicated review page with Inspector actions
        $this->actingAs($this->inspectorLoc1)
            ->get("/en/notifications/{$inspectorPendingNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview', false)
                ->where('testState', 'actionable')
                ->where('patient.id', $imported->Id)
                ->where('availableActions.canInspectorForward', true)
                ->where('availableActions.canInspectorRetest', true)
                ->where('availableActions.canExpertConfirm', false)
            );

        $this->assertNotNull($inspectorPendingNotif->fresh()->read_at);
        $this->assertSame('Imported', $imported->fresh()->Status);

        // Opening backfilled confirmed notification for Employee renders already_decided with no review actions
        /** @var AppNotification $employeeDecidedNotif */
        $employeeDecidedNotif = $this->employeeDev1->notifications()->firstOrFail();
        $this->actingAs($this->employeeDev1)
            ->get("/en/notifications/{$employeeDecidedNotif->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Notification/NotificationReview', false)
                ->where('testState', 'already_decided')
                ->where('patient.id', $confirmed->Id)
                ->where('availableActions.canInspectorForward', false)
                ->where('availableActions.canExpertConfirm', false)
            );

        // Admin cannot open another user's backfilled notification -> 404
        $this->actingAs($this->adminUser)
            ->get("/en/notifications/{$inspectorPendingNotif->id}")
            ->assertStatus(404);

        // If inspectorLoc1 is later transferred to location2, live auth blocks opening their old notification -> 403
        LocationInspector::where('user_id', $this->inspectorLoc1->id)->update(['is_active' => false]);
        LocationInspector::create([
            'location_id' => $this->location2->id,
            'user_id' => $this->inspectorLoc1->id,
            'assigned_at' => now(),
            'is_active' => true,
        ]);

        $this->actingAs($this->inspectorLoc1)
            ->get("/en/notifications/{$inspectorPendingNotif->id}")
            ->assertStatus(403);
    }
}
