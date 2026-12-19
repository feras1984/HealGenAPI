<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\Drug;
use App\Models\Language;
use App\Models\Location;
use App\Models\PatientHeader;
use App\Models\PatientTest;
use App\Models\User;
use App\Services\DrugStatisticsService\DrugStatisticsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DrugStatisticsTest extends TestCase
{
    private Location $locA;
    private Location $locB;
    private Location $locEmpty;
    private Device $devA;
    private Device $devB;
    private User $adminUser;
    private User $expertUser;
    private User $inspectorUser;
    private User $employeeUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge();

        $this->createSchema();
        Drug::create(['name' => 'Cocaine', 'code' => 'COC', 'cut_off' => 300]);
        Drug::create(['name' => 'Cannabinoid', 'code' => 'THC', 'cut_off' => 50]);
        Drug::create(['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000]);
        Drug::create(['name' => 'Fentanyl', 'code' => 'FEN', 'cut_off' => null]);
        $this->seedActorsAndLocations();
    }

    private function createSchema(): void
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
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('device_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('manufacturer')->nullable();
            $table->string('model')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_type_id')->nullable();
            $table->foreignId('location_id')->nullable();
            $table->string('name', 150);
            $table->string('device_code', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_seen_at')->nullable();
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

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('role');
            $table->timestamps();
        });

        Schema::create('drugs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->unique();
            $table->integer('cut_off')->nullable();
            $table->timestamps();
        });

        Schema::create('PatientHeader', function (Blueprint $table) {
            $table->increments('Id');
            $table->string('TestOperator')->nullable();
            $table->string('PatientId');
            $table->string('DonorId')->nullable();
            $table->string('CollectionSite')->nullable();
            $table->string('CupLotNumber')->nullable();
            $table->unsignedBigInteger('DeviceId')->nullable();
            $table->string('DeviceCode', 100)->nullable();
            $table->dateTime('DateTime')->nullable();
            $table->string('SourceFile')->nullable();
            $table->string('IngestionSource', 20)->default('excel');
            $table->string('Status')->default('Imported');
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
        });

        Schema::create('PatientTests', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('PatientHeaderId');
            $table->string('Substance', 100);
            $table->string('DrugName', 150)->nullable();
            $table->integer('CutOff')->nullable();
            $table->string('SoftwareResult', 255)->nullable();
            $table->string('VisualResult', 255)->nullable();
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
        });

        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('url');
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_type')->nullable();
            $table->integer('order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_image')->default(false);
            $table->boolean('is_cover')->default(false);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('location_inspectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id');
            $table->foreignId('user_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    private function seedActorsAndLocations(): void
    {
        Language::create(['name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'is_active' => true]);
        Language::create(['name' => 'العربية', 'code' => 'ar', 'direction' => 'rtl', 'is_active' => true]);

        $this->locA = Location::create(['name' => 'Dubai Healthcare City', 'code' => 'DXB-HC-001', 'is_active' => true]);
        $this->locB = Location::create(['name' => 'Al Barsha Medical Center', 'code' => 'DXB-BAR-002', 'is_active' => true]);
        $this->locEmpty = Location::create(['name' => 'Deira Medical Center', 'code' => 'DXB-DEI-003', 'is_active' => true]);

        $type = DeviceType::create(['name' => 'HealGen D600', 'manufacturer' => 'HealGen', 'model' => 'D600', 'is_active' => true]);
        $this->devA = Device::create(['location_id' => $this->locA->id, 'device_type_id' => $type->id, 'name' => 'D600-A', 'device_code' => 'D600-A', 'is_active' => true]);
        $this->devB = Device::create(['location_id' => $this->locB->id, 'device_type_id' => $type->id, 'name' => 'D600-B', 'device_code' => 'D600-B', 'is_active' => true]);

        $this->adminUser = $this->makeRoleUser('admin@test.local', 'Administrator');
        $this->expertUser = $this->makeRoleUser('expert@test.local', 'Expert');
        $this->inspectorUser = $this->makeRoleUser('inspector@test.local', 'Inspector');
        $this->employeeUser = $this->makeRoleUser('employee@test.local', 'Employee');
    }

    private function makeRoleUser(string $email, string $role): User
    {
        $profile = Admin::create(['first_name' => $role, 'last_name' => 'User', 'role' => $role]);

        return User::create([
            'email' => $email,
            'password' => bcrypt('secret'),
            'reference_id' => $profile->id,
            'reference_type' => Admin::class,
            'is_active' => true,
        ]);
    }

    private function seedSampleData(): void
    {
        // Location A — Sample 1 (Confirmed, 2026-12-01): COC positive, THC negative, AMP invalid
        $hA1 = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-A1',
            'DeviceId' => $this->devA->id,
            'DeviceCode' => $this->devA->device_code,
            'Status' => 'Confirmed',
            'CreatedAt' => '2026-12-01 10:00:00',
        ]);
        $this->insertTest($hA1, 'COC', 'Cocaine', 300, '(+)Positive', '(+)Positive');
        $this->insertTest($hA1, 'THC', 'Cannabinoid', 50, '(-)Negative', '(-)Negative');
        $this->insertTest($hA1, 'AMP', 'Amphetamine', 1000, 'invalid', 'invalid');

        // Location A — Sample 2 (Confirmed, 2026-12-02): COC positive (software only — disagreement!), THC positive
        $hA2 = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-A2',
            'DeviceId' => $this->devA->id,
            'DeviceCode' => $this->devA->device_code,
            'Status' => 'Confirmed',
            'CreatedAt' => '2026-12-02 11:00:00',
        ]);
        $this->insertTest($hA2, 'COC', 'Cocaine', 300, '(+)Positive', '(-)Negative');
        $this->insertTest($hA2, 'THC', 'Cannabinoid', 50, '(+)Positive', '(+)Positive');

        // Location B — Sample 1 (Imported/Pending, 2026-12-02): THC positive, AMP positive, legacy FEN negative (null snapshot)
        $hB1 = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-B1',
            'DeviceId' => $this->devB->id,
            'DeviceCode' => $this->devB->device_code,
            'Status' => 'Imported',
            'CreatedAt' => '2026-12-02 14:00:00',
        ]);
        $this->insertTest($hB1, 'THC', 'Cannabinoid', 50, '(+)Positive', '(+)Positive');
        $this->insertTest($hB1, 'AMP', 'Amphetamine', 1000, '(+)Positive', '(+)Positive');
        $this->insertTest($hB1, 'FEN', null, null, '(-)Negative', '(-)Negative');

        // Location B — Sample 2 (SentToHIS/Confirmed, 2026-12-03): THC positive, COC negative
        $hB2 = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-B2',
            'DeviceId' => $this->devB->id,
            'DeviceCode' => $this->devB->device_code,
            'Status' => 'SentToHIS',
            'CreatedAt' => '2026-12-03 09:00:00',
        ]);
        $this->insertTest($hB2, 'THC', 'Cannabinoid', 50, '(+)Positive', '(+)Positive');
        $this->insertTest($hB2, 'COC', 'Cocaine', 300, '(-)Negative', '(-)Negative');

        // Unassigned Location — Sample 1 (Imported, 2026-12-03): FEN positive (legacy null snapshot)
        $hU1 = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-U1',
            'DeviceId' => null,
            'DeviceCode' => null,
            'Status' => 'Imported',
            'CreatedAt' => '2026-12-03 16:00:00',
        ]);
        $this->insertTest($hU1, 'FEN', null, null, '(+)Positive', '(+)Positive');
    }

    private function insertTest(int $headerId, string $substance, ?string $drugName, ?int $cutOff, ?string $sw, ?string $vis): void
    {
        DB::table('PatientTests')->insert([
            'PatientHeaderId' => $headerId,
            'Substance' => $substance,
            'DrugName' => $drugName,
            'CutOff' => $cutOff,
            'SoftwareResult' => $sw,
            'VisualResult' => $vis,
            'CreatedAt' => now(),
        ]);
    }

    public function test_role_authorization_allows_admin_and_expert_and_blocks_inspector_and_employee(): void
    {
        $this->seedSampleData();

        // Unauthenticated rejected
        $this->getJson('/drug-statistics/data')->assertStatus(401);

        // Admin & Expert allowed on JSON endpoint & Inertia pages (EN/AR + bare redirect)
        $this->actingAs($this->adminUser)->getJson('/drug-statistics/data')->assertOk()->assertJsonPath('status', true);
        $this->actingAs($this->expertUser)->getJson('/drug-statistics/data')->assertOk()->assertJsonPath('status', true);

        $this->actingAs($this->adminUser)->get('/drug-statistics')->assertRedirect('/en/drug-statistics');
        $this->actingAs($this->adminUser)
            ->get('/en/drug-statistics')
            ->assertOk()
            ->assertSee('Admin\/DrugStatistics\/DrugStatistics', false);
        $this->actingAs($this->expertUser)
            ->get('/ar/drug-statistics')
            ->assertOk()
            ->assertSee('Admin\/DrugStatistics\/DrugStatistics', false);

        // Inspector & Employee strictly forbidden (403)
        $this->actingAs($this->inspectorUser)->getJson('/drug-statistics/data')->assertStatus(403);
        $this->actingAs($this->employeeUser)->getJson('/drug-statistics/data')->assertStatus(403);
        $this->actingAs($this->inspectorUser)->get('/en/drug-statistics')->assertStatus(403);
        $this->actingAs($this->employeeUser)->get('/en/drug-statistics')->assertStatus(403);
    }

    public function test_global_and_per_location_most_consumed_rankings_heatmap_and_time_series(): void
    {
        $this->seedSampleData();

        $service = app(DrugStatisticsService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $stats = $service->getStatistics();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Constant query count (exactly 2 queries: locations + single joined PatientTests query)
        $this->assertCount(2, $queries, 'DrugStatisticsService must run in exactly 2 queries with zero N+1.');

        // Global KPIs: 5 samples, 11 test rows, 6 positive (THC=3, COC=2, AMP=1? Wait: THC=3, COC=2, AMP=1, FEN=1 => 7 positive!), 3 negative, 1 abnormal
        $this->assertSame(5, $stats['kpis']['totalSamples']);
        $this->assertSame(5, $stats['kpis']['positiveSamplesCount']);
        $this->assertSame(11, $stats['kpis']['totalDrugTests']);
        $this->assertSame(7, $stats['kpis']['totalPositive']);
        $this->assertSame(3, $stats['kpis']['totalNegative']);
        $this->assertSame(1, $stats['kpis']['totalAbnormal']);
        // 10 of 11 rows agreed between software and visual (hA2 COC disagreed) => 90.9%
        $this->assertSame(90.9, $stats['kpis']['softwareVisualAgreementRate']);

        // Global #1 Most Consumed = THC (3 positives: 1 in Loc A, 2 in Loc B)
        $this->assertSame('THC', $stats['kpis']['mostConsumedOverall']['drugCode']);
        $this->assertSame('Cannabinoid', $stats['kpis']['mostConsumedOverall']['drugName']);
        $this->assertSame(50, $stats['kpis']['mostConsumedOverall']['cutOff']);
        $this->assertSame(3, $stats['kpis']['mostConsumedOverall']['positiveCount']);

        // Global ordered ranking: #1 THC (3), #2 COC (2), #3 AMP (1, 50%) vs FEN (1, 50%) -> alphabetically AMP ("Amphetamine") before FEN
        $allCodes = array_column($stats['allLocations'], 'drugCode');
        $this->assertSame(['THC', 'COC', 'AMP', 'FEN'], $allCodes);
        $this->assertSame(1, $stats['allLocations'][0]['rank']);
        $this->assertSame(2, $stats['allLocations'][0]['locationsDetectedCount']); // Loc A & Loc B

        // Verify COC software vs visual discrepancy captured accurately
        $cocGlobal = $stats['allLocations'][1];
        $this->assertSame(2, $cocGlobal['softwarePositiveCount']);
        $this->assertSame(1, $cocGlobal['visualPositiveCount']);

        // Per-location verification
        $byLocKey = collect($stats['byLocation'])->keyBy('locationKey');

        // Location A: #1 Most Consumed = COC (2 positives), #2 THC (1 positive), #3 AMP (0 positive, 1 abnormal)
        $locA = $byLocKey['loc:' . $this->locA->id];
        $this->assertSame(2, $locA['samplesCount']);
        $this->assertSame(3, $locA['totalPositive']);
        $this->assertSame('COC', $locA['mostConsumed']['drugCode']);
        $this->assertSame('Cocaine', $locA['mostConsumed']['drugName']);
        $this->assertSame(['COC', 'THC', 'AMP'], array_column($locA['substances'], 'drugCode'));

        // Location B: #1 Most Consumed = THC (2 positives), #2 AMP (1 positive), #3 COC/FEN (0 positives)
        $locB = $byLocKey['loc:' . $this->locB->id];
        $this->assertSame(2, $locB['samplesCount']);
        $this->assertSame(3, $locB['totalPositive']);
        $this->assertSame('THC', $locB['mostConsumed']['drugCode']);
        $this->assertSame('Cannabinoid', $locB['mostConsumed']['drugName']);
        $this->assertSame('THC', $locB['substances'][0]['drugCode']);
        $this->assertSame('AMP', $locB['substances'][1]['drugCode']);

        // Empty Location C included cleanly with 0 tests and mostConsumed = null
        $locEmpty = $byLocKey['loc:' . $this->locEmpty->id];
        $this->assertSame(0, $locEmpty['totalDrugTests']);
        $this->assertNull($locEmpty['mostConsumed']);

        // Unassigned Location reconciled cleanly with FEN positive
        $unassigned = $byLocKey['unassigned'];
        $this->assertTrue($unassigned['isUnassigned']);
        $this->assertSame(1, $unassigned['totalPositive']);
        $this->assertSame('FEN', $unassigned['mostConsumed']['drugCode']);
        $this->assertNull($unassigned['mostConsumed']['drugName']);

        // Mathematical reconciliation: sum of location drug tests == global totalDrugTests
        $sumLocTests = collect($stats['byLocation'])->sum('totalDrugTests');
        $sumLocPos = collect($stats['byLocation'])->sum('totalPositive');
        $this->assertSame($stats['kpis']['totalDrugTests'], $sumLocTests);
        $this->assertSame($stats['kpis']['totalPositive'], $sumLocPos);

        // Time series has 3 dates (Dec 01, Dec 02, Dec 03)
        $this->assertSame(['2026-12-01', '2026-12-02', '2026-12-03'], array_column($stats['timeSeries'], 'date'));
        $this->assertSame(1, $stats['timeSeries'][0]['positiveCount']); // Dec 01: COC
        $this->assertSame(4, $stats['timeSeries'][1]['positiveCount']); // Dec 02: COC, THC, THC, AMP
        $this->assertSame(2, $stats['timeSeries'][2]['positiveCount']); // Dec 03: THC, FEN

        // Heatmap highlights #1 cell per location
        $this->assertSame(2, $stats['heatmap']['maxPositive']);
        $heatmapLocA = collect($stats['heatmap']['locations'])->firstWhere('locationKey', 'loc:' . $this->locA->id);
        $this->assertTrue($heatmapLocA['cells']['code:COC']['isLocationTop']);
    }

    public function test_filters_for_status_scope_date_range_location_and_drug(): void
    {
        $this->seedSampleData();
        $service = app(DrugStatisticsService::class);

        // statusScope = confirmed (includes Confirmed + SentToHIS: hA1, hA2, hB2 => 7 rows, 4 positive)
        $confirmed = $service->getStatistics(['statusScope' => 'confirmed']);
        $this->assertSame(3, $confirmed['kpis']['totalSamples']);
        $this->assertSame(7, $confirmed['kpis']['totalDrugTests']);
        $this->assertSame(4, $confirmed['kpis']['totalPositive']);

        // Date range filter: only 2026-12-02 (hA2 + hB1 => 5 rows, 4 positive)
        $dec02 = $service->getStatistics(['dateFrom' => '2026-12-02', 'dateTo' => '2026-12-02']);
        $this->assertSame(2, $dec02['kpis']['totalSamples']);
        $this->assertSame(5, $dec02['kpis']['totalDrugTests']);
        $this->assertSame(4, $dec02['kpis']['totalPositive']);

        // Location filter: Location B only
        $onlyLocB = $service->getStatistics(['locationId' => $this->locB->id]);
        $this->assertSame(2, $onlyLocB['kpis']['totalSamples']);
        $this->assertCount(1, $onlyLocB['byLocation']);
        $this->assertSame('THC', $onlyLocB['kpis']['mostConsumedOverall']['drugCode']);

        // Drug filter: COC only
        $onlyCoc = $service->getStatistics(['drugCode' => 'COC']);
        $this->assertCount(1, $onlyCoc['allLocations']);
        $this->assertSame('COC', $onlyCoc['allLocations'][0]['drugCode']);
        $this->assertSame(3, $onlyCoc['allLocations'][0]['totalTested']);
        $this->assertSame(2, $onlyCoc['allLocations'][0]['positiveCount']);
    }
}
