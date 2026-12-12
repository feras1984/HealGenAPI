<?php

namespace Tests\Feature;

use App\Facades\PatientService\PatientHeaderService as PatientHeaderServiceFacade;
use App\Facades\PatientService\PatientTestService as PatientTestServiceFacade;
use App\Models\Admin;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\DeviceUser;
use App\Models\Drug;
use App\Models\Location;
use App\Models\LocationInspector;
use App\Models\PatientHeader;
use App\Models\PatientTest;
use App\Models\User;
use App\Services\AdminDashboardService\AdminDashboardService;
use App\Services\EmployeeService\EmployeeDashboardService;
use App\Services\InspectorService\InspectorService;
use App\Services\MonitorService\MonitorService;
use App\Services\PatientService\TestAttachmentStorageService;
use App\Services\SupervisorService\SupervisorService;
use Database\Seeders\DrugSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Tests\TestCase;

class PatientTestDrugMappingAndIngestionTest extends TestCase
{
    private Location $location;
    private Device $device;
    private User $adminUser;
    private User $inspectorUser;
    private User $employeeUser;
    /** @var array<int, UploadedFile> */
    private array $uploadedFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge();
        DB::statement('PRAGMA foreign_keys = ON');
        Storage::fake(TestAttachmentStorageService::DISK);

        $this->createSchema();
        DrugSeeder::seedMasterDrugs();
        $this->seedActorsAndDevice();
    }

    protected function tearDown(): void
    {
        $this->uploadedFiles = [];
        parent::tearDown();
    }

    private function createSchema(): void
    {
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

        Schema::create('device_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id');
            $table->foreignId('user_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('location_inspectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id');
            $table->foreignId('user_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('drugs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->unique('uq_drugs_code');
            $table->unsignedInteger('cut_off');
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
            $table->unsignedBigInteger('DrugId')->nullable();
            $table->string('Substance', 100);
            $table->string('SoftwareResult', 255)->nullable();
            $table->string('VisualResult', 255)->nullable();
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();

            $table->foreign('DrugId', 'FK_PatientTests_Drugs')
                ->references('id')
                ->on('drugs')
                ->nullOnDelete();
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
    }

    private function seedActorsAndDevice(): void
    {
        $this->location = Location::create([
            'name' => 'Dubai Healthcare City',
            'code' => 'DXB-HC-001',
            'is_active' => true,
        ]);

        $deviceType = DeviceType::create([
            'name' => 'HealGen D600',
            'manufacturer' => 'HealGen',
            'model' => 'D600',
            'is_active' => true,
        ]);

        $this->device = Device::create([
            'location_id' => $this->location->id,
            'device_type_id' => $deviceType->id,
            'name' => 'HealGen D600 - HC01',
            'device_code' => 'D600-HC-001',
            'is_active' => true,
        ]);

        $adminProfile = Admin::create(['first_name' => 'System', 'last_name' => 'Admin', 'role' => 'Administrator']);
        $this->adminUser = User::create([
            'email' => 'admin@example.test',
            'password' => bcrypt('secret'),
            'reference_id' => $adminProfile->id,
            'reference_type' => Admin::class,
            'is_active' => true,
        ]);

        $inspectorProfile = Admin::create(['first_name' => 'Lead', 'last_name' => 'Inspector', 'role' => 'Inspector']);
        $this->inspectorUser = User::create([
            'email' => 'inspector@example.test',
            'password' => bcrypt('secret'),
            'reference_id' => $inspectorProfile->id,
            'reference_type' => Admin::class,
            'is_active' => true,
        ]);
        LocationInspector::create([
            'location_id' => $this->location->id,
            'user_id' => $this->inspectorUser->id,
            'is_active' => true,
        ]);

        $employeeProfile = Admin::create(['first_name' => 'Lab', 'last_name' => 'Employee', 'role' => 'Employee']);
        $this->employeeUser = User::create([
            'email' => 'employee@example.test',
            'password' => bcrypt('secret'),
            'reference_id' => $employeeProfile->id,
            'reference_type' => Admin::class,
            'is_active' => true,
        ]);
        DeviceUser::create([
            'device_id' => $this->device->id,
            'user_id' => $this->employeeUser->id,
            'is_active' => true,
        ]);
    }

    public function test_map_test_model_returns_drug_metadata_and_preserves_existing_fields(): void
    {
        $header = PatientHeader::create([
            'PatientId' => 'P-MAP-001',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
            'CreatedAt' => '2026-11-26 10:00:00',
            'UpdatedAt' => '2026-11-26 10:00:00',
        ]);

        $amp = Drug::where('code', 'AMP')->firstOrFail();

        $linkedTest = PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'DrugId' => $amp->id,
            'Substance' => 'AMP',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
        ]);
        DB::table('PatientTests')
            ->where('Id', $linkedTest->Id)
            ->update(['CreatedAt' => '2026-11-26 10:00:00']);

        $loaded = PatientTest::with('drug')->findOrFail($linkedTest->Id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $mapped = PatientTestServiceFacade::mapTestModel($loaded);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'mapTestModel must issue 0 queries when drug relation is eager-loaded.');
        $this->assertSame($linkedTest->Id, $mapped['id']);
        $this->assertSame($header->Id, $mapped['patientHeaderId']);
        $this->assertSame('AMP', $mapped['substance']);
        $this->assertSame($amp->id, $mapped['drugId']);
        $this->assertSame('AMP', $mapped['drugCode']);
        $this->assertSame('Amphetamine', $mapped['drugName']);
        $this->assertSame(1000, $mapped['cutOff']);
        $this->assertSame('(-)Negative', $mapped['softwareResult']);
        $this->assertSame('(-)Negative', $mapped['visualResult']);
        $this->assertSame('Nov 26, 2026', $mapped['createdAt']);
    }

    public function test_map_test_model_handles_null_drug_id_safely_with_zero_queries(): void
    {
        $header = PatientHeader::create([
            'PatientId' => 'P-NULL-001',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
            'CreatedAt' => '2026-11-26 10:00:00',
        ]);

        $unmatchedTest = PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'DrugId' => null,
            'Substance' => 'FEN',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => '2026-11-26 10:00:00',
        ]);

        // Load WITHOUT eager-loading drug to verify zero queries are triggered when DrugId is NULL
        $fresh = PatientTest::findOrFail($unmatchedTest->Id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $mapped = PatientTestServiceFacade::mapTestModel($fresh);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'mapTestModel must issue 0 queries when DrugId is NULL.');
        $this->assertSame('FEN', $mapped['substance']);
        $this->assertNull($mapped['drugId']);
        $this->assertSame('FEN', $mapped['drugCode']);
        $this->assertNull($mapped['drugName']);
        $this->assertNull($mapped['cutOff']);
    }

    public function test_no_n_plus_one_queries_across_patient_and_dashboard_services(): void
    {
        $allDrugs = Drug::orderBy('id')->get();

        // Create 1 patient with 2 tests first and record baseline query counts
        $header1 = PatientHeader::create([
            'PatientId' => 'P-N1-1',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        foreach ($allDrugs->take(2) as $drug) {
            PatientTest::create([
                'PatientHeaderId' => $header1->Id,
                'DrugId' => $drug->id,
                'Substance' => $drug->code,
                'SoftwareResult' => '(-)Negative',
                'VisualResult' => '(-)Negative',
            ]);
        }

        $baselineCounts = $this->measureServiceQueryCounts();

        // Add 2 more patients with all 16 drugs each (+32 test rows) plus 1 unmatched row each
        foreach ([2, 3] as $n) {
            $header = PatientHeader::create([
                'PatientId' => "P-N1-{$n}",
                'DeviceId' => $this->device->id,
                'DeviceCode' => $this->device->device_code,
                'Status' => 'Imported',
                'IngestionSource' => 'excel',
                'CreatedAt' => now(),
                'UpdatedAt' => now(),
            ]);

            foreach ($allDrugs as $drug) {
                PatientTest::create([
                    'PatientHeaderId' => $header->Id,
                    'DrugId' => $drug->id,
                    'Substance' => $drug->code,
                    'SoftwareResult' => '(-)Negative',
                    'VisualResult' => '(-)Negative',
                ]);
            }

            PatientTest::create([
                'PatientHeaderId' => $header->Id,
                'DrugId' => null,
                'Substance' => 'FEN',
                'SoftwareResult' => '(-)Negative',
                'VisualResult' => '(-)Negative',
            ]);
        }

        $scaledCounts = $this->measureServiceQueryCounts();

        foreach ($baselineCounts as $serviceName => $baselineQueryCount) {
            $this->assertSame(
                $baselineQueryCount,
                $scaledCounts[$serviceName],
                "N+1 query detected in {$serviceName}: baseline={$baselineQueryCount}, scaled={$scaledCounts[$serviceName]}"
            );
        }

        // Also verify mapPatientModel fallback loads drugs in 1 batch query when tests was preloaded without drug
        $headerWithTestsOnly = PatientHeader::with([
            'device.location',
            'device.deviceType',
            'tests',
            'file',
            'latestInspectorAction.user.reference',
            'latestSupervisorAction.user.reference',
            'actions.user.reference',
        ])->findOrFail(PatientHeader::where('PatientId', 'P-N1-2')->value('Id'));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $mapped = PatientHeaderServiceFacade::mapPatientModel($headerWithTestsOnly);
        $fallbackQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $fallbackQueries, 'Fallback should batch-load drugs in exactly 1 query for 17 tests.');
        $this->assertCount(17, $mapped['tests']);
        $ampRow = collect($mapped['tests'])->firstWhere('substance', 'AMP');
        $this->assertSame('Amphetamine', $ampRow['drugName']);
        $this->assertSame(1000, $ampRow['cutOff']);
        $fenRow = collect($mapped['tests'])->firstWhere('substance', 'FEN');
        $this->assertNull($fenRow['drugName']);
        $this->assertNull($fenRow['cutOff']);
    }

    /**
     * @return array<string, int>
     */
    private function measureServiceQueryCounts(): array
    {
        $services = [
            'PatientHeaderService::getPatients' => fn () => PatientHeaderServiceFacade::getPatients($this->adminUser),
            'SupervisorService::getTestsByView' => fn () => app(SupervisorService::class)->getTestsByView(['view' => 'pending']),
            'InspectorService::getPendingQueue' => fn () => app(InspectorService::class)->getPendingQueue([], $this->inspectorUser, $this->location->id),
            'MonitorService::getTestOperations' => fn () => app(MonitorService::class)->getTestOperations(),
            'AdminDashboardService::getRecentSystemOperations' => fn () => app(AdminDashboardService::class)->getRecentSystemOperations(),
            'EmployeeDashboardService::getMyDeviceTests' => fn () => app(EmployeeDashboardService::class)->getMyDeviceTests([$this->device->id]),
        ];

        $counts = [];
        foreach ($services as $name => $callable) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $result = $callable();
            $counts[$name] = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertNotEmpty($result, "{$name} should return mapped patients.");
        }

        return $counts;
    }

    public function test_excel_ingestion_links_matched_drugs_and_safely_preserves_unmatched_without_pii_logs(): void
    {
        $testHandler = new TestHandler();
        $channelLogger = Log::channel('device');
        $monolog = method_exists($channelLogger, 'getLogger') ? $channelLogger->getLogger() : null;
        if ($monolog instanceof Logger) {
            $monolog->pushHandler($testHandler);
        }

        $response = $this->postJson('/api/device/imports', [
            'device_code' => $this->device->device_code,
            'file_name' => 'excel_drug_link_test.xlsx',
            'file_hash' => str_repeat('a', 64),
            'patient' => [
                'test_operator' => 'Tech-Secret-Name',
                'patient_id' => 'PAT-SENSITIVE-999',
                'donor_id' => 'DONOR-SENSITIVE-888',
                'collection_site' => 'Site A',
                'cup_lot_number' => 'LOT-100',
                'date_time' => '2026-12-12 09:00:00',
            ],
            'tests' => [
                ['substance' => 'AMP', 'software_result' => '(-)Negative', 'visual_result' => '(-)Negative'],
                ['substance' => 'thc', 'software_result' => '(+)Positive', 'visual_result' => '(+)Positive'],
                ['substance' => 'K2', 'software_result' => '(-)Negative', 'visual_result' => '(-)Negative'],
                ['substance' => 'FEN', 'software_result' => '(-)Negative', 'visual_result' => '(-)Negative'],
            ],
        ]);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'duplicate' => false,
            'tests_inserted' => 4,
            'ingestion_source' => 'excel',
        ]);

        $headerId = $response->json('patient_header_id');
        $header = PatientHeader::with('tests.drug')->findOrFail($headerId);
        $mapped = PatientHeaderServiceFacade::mapPatientModel($header);

        $bySubstance = collect($mapped['tests'])->keyBy('substance');

        $ampDrug = Drug::where('code', 'AMP')->firstOrFail();
        $thcDrug = Drug::where('code', 'THC')->firstOrFail();
        $k2Drug = Drug::where('code', 'K2')->firstOrFail();

        $this->assertSame($ampDrug->id, $bySubstance['AMP']['drugId']);
        $this->assertSame('Amphetamine', $bySubstance['AMP']['drugName']);
        $this->assertSame(1000, $bySubstance['AMP']['cutOff']);

        $this->assertSame($thcDrug->id, $bySubstance['thc']['drugId']);
        $this->assertSame('THC', $bySubstance['thc']['drugCode']);
        $this->assertSame('Cannabinoid', $bySubstance['thc']['drugName']);
        $this->assertSame(50, $bySubstance['thc']['cutOff']);

        $this->assertSame($k2Drug->id, $bySubstance['K2']['drugId']);
        $this->assertSame('Synthetic Cannabinoids (Spice)', $bySubstance['K2']['drugName']);
        $this->assertSame(25, $bySubstance['K2']['cutOff']);

        $this->assertNull($bySubstance['FEN']['drugId']);
        $this->assertSame('FEN', $bySubstance['FEN']['substance']);
        $this->assertSame('FEN', $bySubstance['FEN']['drugCode']);
        $this->assertNull($bySubstance['FEN']['drugName']);
        $this->assertNull($bySubstance['FEN']['cutOff']);

        // Verify unmatched warning was logged cleanly with zero patient/donor/substance PII
        $records = $testHandler->getRecords();
        $warning = collect($records)->first(fn ($r) => ($r->context['event'] ?? null) === 'unmatched_drug_codes');
        $this->assertNotNull($warning);
        $this->assertSame(1, $warning->context['unmatched_drug_count']);

        $serializedLogs = json_encode(array_map(fn ($r) => [$r->message, $r->context], $records));
        $this->assertStringNotContainsString('PAT-SENSITIVE-999', (string) $serializedLogs);
        $this->assertStringNotContainsString('DONOR-SENSITIVE-888', (string) $serializedLogs);
        $this->assertStringNotContainsString('Tech-Secret-Name', (string) $serializedLogs);
        $this->assertStringNotContainsString('FEN', (string) $serializedLogs);
    }

    public function test_pdf_ingestion_links_matched_drugs_and_safely_preserves_unmatched_with_pdf_attachment(): void
    {
        $pdfBytes = "%PDF-1.4\n"
            . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
            . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n"
            . "4 0 obj\n<< /Length 12 >>\nstream\nDRUG-LINK-OK\nendstream\nendobj\n"
            . "%%EOF\n";
        $pdfHash = hash('sha256', $pdfBytes);

        $uploadedPdf = UploadedFile::fake()->createWithContent('Test-DrugLink.pdf', $pdfBytes)->mimeType('application/pdf');
        if (isset($uploadedPdf->tempFile) && is_resource($uploadedPdf->tempFile)) {
            fflush($uploadedPdf->tempFile);
        }
        $this->uploadedFiles[] = $uploadedPdf;

        $payload = [
            'device_code' => $this->device->device_code,
            'file_name' => 'Test-DrugLink.pdf',
            'file_hash' => $pdfHash,
            'patient' => [
                'test_operator' => 'Op-1',
                'patient_id' => 'P-PDF-DRUG-001',
                'donor_id' => null,
                'collection_site' => 'Site PDF',
                'cup_lot_number' => 'LOT-PDF',
                'date_time' => '2026-12-12 10:30:00',
            ],
            'tests' => [
                ['substance' => 'COC', 'software_result' => '(-)Negative', 'visual_result' => null],
                ['substance' => 'MDMA', 'software_result' => '(+)Positive', 'visual_result' => null],
                ['substance' => 'BUP', 'software_result' => '(-)Negative', 'visual_result' => null],
                ['substance' => 'MET', 'software_result' => '(-)Negative', 'visual_result' => null],
                ['substance' => 'MOP', 'software_result' => '(-)Negative', 'visual_result' => null],
            ],
        ];

        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/api/device/imports', [
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'report_pdf' => $uploadedPdf,
            ]);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'duplicate' => false,
            'tests_inserted' => 5,
            'ingestion_source' => 'pdf',
        ]);

        $headerId = $response->json('patient_header_id');
        $header = PatientHeader::with(['tests.drug', 'file'])->findOrFail($headerId);
        $this->assertNotNull($header->file);

        $mapped = PatientHeaderServiceFacade::mapPatientModel($header);
        $bySubstance = collect($mapped['tests'])->keyBy('substance');

        $this->assertSame('Cocaine', $bySubstance['COC']['drugName']);
        $this->assertSame(300, $bySubstance['COC']['cutOff']);
        $this->assertSame('Methylenedioxymethamphetamine', $bySubstance['MDMA']['drugName']);
        $this->assertSame(500, $bySubstance['MDMA']['cutOff']);
        $this->assertSame('Buprenorphine', $bySubstance['BUP']['drugName']);
        $this->assertSame(5, $bySubstance['BUP']['cutOff']);

        $this->assertNull($bySubstance['MET']['drugId']);
        $this->assertNull($bySubstance['MET']['drugName']);
        $this->assertNull($bySubstance['MET']['cutOff']);
        $this->assertNull($bySubstance['MOP']['drugId']);
        $this->assertNull($bySubstance['MOP']['drugName']);
        $this->assertNull($bySubstance['MOP']['cutOff']);
    }
}
