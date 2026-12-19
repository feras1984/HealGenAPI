<?php

namespace Tests\Feature;

use App\Facades\PatientService\PatientHeaderService as PatientHeaderServiceFacade;
use App\Models\Admin;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\Drug;
use App\Models\Language;
use App\Models\Location;
use App\Models\PatientHeader;
use App\Models\User;
use App\Services\DrugStatisticsService\DrugStatisticsService;
use App\Services\PatientService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DrugHistoricalSnapshotTest extends TestCase
{
    private Device $device;
    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'services.his.api_key' => 'test-his-key',
        ]);
        DB::purge();

        $this->createSchema();
        $this->seedBaseData();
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
            $table->string('code', 50)->unique('uq_drugs_code');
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
            $table->dateTime('ProcessedAt')->nullable();
            $table->string('Status')->default('Imported');
            $table->string('FileHash')->nullable()->unique();
            $table->text('ErrorMessage')->nullable();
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

        Schema::create('patient_test_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('patient_header_id');
            $table->foreignId('location_id')->nullable();
            $table->foreignId('user_id');
            $table->string('role');
            $table->string('action');
            $table->string('previous_status');
            $table->string('new_status');
            $table->text('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('url');
            $table->unsignedBigInteger('reference_id');
            $table->string('reference_type');
            $table->integer('order');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_image')->default(true);
            $table->boolean('is_cover')->default(false);
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    private function seedBaseData(): void
    {
        Language::create(['name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'is_active' => true]);

        $loc = Location::create(['name' => 'Central Lab', 'code' => 'CL-01']);
        $dt = DeviceType::create(['name' => 'HealGen D600']);
        $this->device = Device::create([
            'location_id' => $loc->id,
            'device_type_id' => $dt->id,
            'name' => 'D600 #1',
            'device_code' => 'D600-CL-001',
            'is_active' => true,
        ]);

        $adminRef = Admin::create(['first_name' => 'Super', 'last_name' => 'Admin', 'role' => 'Administrator']);
        $this->adminUser = User::create([
            'email' => 'admin@healgen.test',
            'reference_id' => $adminRef->id,
            'reference_type' => Admin::class,
        ]);
    }

    public function test_changing_drug_name_and_cutoff_preserves_historical_snapshots_and_applies_only_to_new_tests(): void
    {
        // Step 1: Configure Amphetamine | AMP | 1000
        $amp = Drug::create([
            'name' => 'Amphetamine',
            'code' => 'AMP',
            'cut_off' => 1000,
        ]);

        // Step 2: Ingest Test #1 under original configuration
        $firstImport = $this->postJson('/api/device/imports', [
            'device_id' => $this->device->id,
            'device_code' => $this->device->device_code,
            'file_name' => 'first.xlsx',
            'file_hash' => str_repeat('1', 64),
            'patient' => [
                'patient_id' => 'P-OLD-1000',
            ],
            'tests' => [
                [
                    'substance' => 'AMP',
                    'software_result' => '(+)Positive',
                    'visual_result' => '(+)Positive',
                ],
            ],
        ]);
        $firstImport->assertStatus(201);
        $firstHeaderId = $firstImport->json('patient_header_id');

        // Step 3: Admin updates AMP configuration to Amphetamine (Updated) | AMP | 500
        $this->actingAs($this->adminUser)
            ->patchJson("/drug-configuration/{$amp->id}", [
                'name' => 'Amphetamine (Updated)',
                'code' => 'AMP',
                'cut_off' => 500,
            ])
            ->assertOk();

        // Step 4: Ingest Test #2 under updated configuration
        $secondImport = $this->postJson('/api/device/imports', [
            'device_id' => $this->device->id,
            'device_code' => $this->device->device_code,
            'file_name' => 'second.xlsx',
            'file_hash' => str_repeat('2', 64),
            'patient' => [
                'patient_id' => 'P-NEW-500',
            ],
            'tests' => [
                [
                    'substance' => 'AMP',
                    'software_result' => '(-)Negative',
                    'visual_result' => '(-)Negative',
                ],
            ],
        ]);
        $secondImport->assertStatus(201);
        $secondHeaderId = $secondImport->json('patient_header_id');

        // Step 5: Verify DB snapshots
        $this->assertDatabaseHas('PatientTests', [
            'PatientHeaderId' => $firstHeaderId,
            'Substance' => 'AMP',
            'DrugName' => 'Amphetamine',
            'CutOff' => 1000,
        ]);
        $this->assertDatabaseHas('PatientTests', [
            'PatientHeaderId' => $secondHeaderId,
            'Substance' => 'AMP',
            'DrugName' => 'Amphetamine (Updated)',
            'CutOff' => 500,
        ]);

        // Step 6: Verify API & PatientDetails responses return original values for Test #1 with ZERO queries to dbo.drugs
        DB::flushQueryLog();
        DB::enableQueryLog();

        $oldHeader = PatientHeader::with('tests')->findOrFail($firstHeaderId);
        $mappedOld = PatientHeaderServiceFacade::mapPatientModel($oldHeader);

        $hisTestsOld = app(PatientService::class)->getPatientTests($firstHeaderId)->all();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        foreach ($queries as $q) {
            $this->assertStringNotContainsString(
                'drugs',
                strtolower((string) ($q['query'] ?? '')),
                'Historical patient test retrieval must NEVER query dbo.drugs.'
            );
        }

        $this->assertSame('Amphetamine', $mappedOld['tests'][0]['drugName']);
        $this->assertSame(1000, $mappedOld['tests'][0]['cutOff']);
        $this->assertArrayNotHasKey('drugId', $mappedOld['tests'][0]);

        $this->assertSame('Amphetamine', $hisTestsOld[0]['drugName']);
        $this->assertSame(1000, $hisTestsOld[0]['cutOff']);
        $this->assertArrayNotHasKey('drugId', $hisTestsOld[0]);

        // Verify TestDetails Inertia endpoint returns exact historical snapshot for Test #1
        $detailsResponse = $this->actingAs($this->adminUser)
            ->get("/en/tests/{$firstHeaderId}");
        $detailsResponse->assertOk();
        $this->assertStringContainsString('Amphetamine', $detailsResponse->getContent());
        $this->assertStringContainsString('1000', $detailsResponse->getContent());

        // Verify Test #2 reflects the updated configuration
        $newHeader = PatientHeader::with('tests')->findOrFail($secondHeaderId);
        $mappedNew = PatientHeaderServiceFacade::mapPatientModel($newHeader);
        $this->assertSame('Amphetamine (Updated)', $mappedNew['tests'][0]['drugName']);
        $this->assertSame(500, $mappedNew['tests'][0]['cutOff']);

        // Verify DrugStatistics queries zero dbo.drugs rows
        DB::flushQueryLog();
        DB::enableQueryLog();
        $stats = app(DrugStatisticsService::class)->getStatistics(['drugCode' => 'AMP']);
        $statsQueries = DB::getQueryLog();
        DB::disableQueryLog();

        foreach ($statsQueries as $q) {
            $this->assertStringNotContainsString('drugs', strtolower((string) ($q['query'] ?? '')));
        }
        $this->assertSame(2, $stats['kpis']['totalDrugTests']);
    }
}
