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
        $this->seedConfiguredDrugs();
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

    private function seedConfiguredDrugs(): void
    {
        Drug::create(['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000]);
        Drug::create(['name' => 'Cannabinoid', 'code' => 'THC', 'cut_off' => 50]);
        Drug::create(['name' => 'Cocaine', 'code' => 'COC', 'cut_off' => 300]);
        Drug::create(['name' => 'Methylenedioxymethamphetamine', 'code' => 'MDMA', 'cut_off' => 500]);
        Drug::create(['name' => 'Buprenorphine', 'code' => 'BUP', 'cut_off' => 5]);
        Drug::create(['name' => 'Fentanyl', 'code' => 'FEN', 'cut_off' => null]);
        Drug::create(['name' => 'Zero Cutoff Drug', 'code' => 'ZRO', 'cut_off' => 0]);
    }

    private function seedActorsAndDevice(): void
    {
        $this->location = Location::create(['name' => 'Dubai Central Lab', 'code' => 'DXB-01']);
        $deviceType = DeviceType::create(['name' => 'HealGen D600', 'manufacturer' => 'HealGen', 'model' => 'D600']);
        $this->device = Device::create([
            'location_id' => $this->location->id,
            'device_type_id' => $deviceType->id,
            'name' => 'HealGen D600 #1',
            'device_code' => 'D600-DXB-001',
            'is_active' => true,
        ]);

        $adminRef = Admin::create(['first_name' => 'Super', 'last_name' => 'Admin', 'role' => 'Administrator']);
        $this->adminUser = User::create([
            'email' => 'admin@healgen.test',
            'reference_id' => $adminRef->id,
            'reference_type' => Admin::class,
        ]);

        $inspRef = Admin::create(['first_name' => 'Lab', 'last_name' => 'Inspector', 'role' => 'Inspector']);
        $this->inspectorUser = User::create([
            'email' => 'inspector@healgen.test',
            'reference_id' => $inspRef->id,
            'reference_type' => Admin::class,
        ]);
        LocationInspector::create([
            'location_id' => $this->location->id,
            'user_id' => $this->inspectorUser->id,
            'is_active' => true,
        ]);

        $empRef = Admin::create(['first_name' => 'Lab', 'last_name' => 'Employee', 'role' => 'Employee']);
        $this->employeeUser = User::create([
            'email' => 'employee@healgen.test',
            'reference_id' => $empRef->id,
            'reference_type' => Admin::class,
        ]);
        DeviceUser::create([
            'device_id' => $this->device->id,
            'user_id' => $this->employeeUser->id,
            'is_active' => true,
        ]);
    }

    private function makeValidPdfBytes(string $marker = 'HEALGEN-SNAPSHOT-PDF'): string
    {
        return "%PDF-1.4\n"
            . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
            . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>\nendobj\n"
            . "4 0 obj\n<< /Length " . strlen($marker) . " >>\nstream\n{$marker}\nendstream\nendobj\n"
            . "%%EOF\n";
    }

    private function makeUploadedPdf(string $fileName, string $pdfBytes): UploadedFile
    {
        $file = UploadedFile::fake()->createWithContent($fileName, $pdfBytes);
        $file->mimeType('application/pdf');
        if (isset($file->tempFile) && is_resource($file->tempFile)) {
            fflush($file->tempFile);
        }
        $this->uploadedFiles[] = $file;

        return $file;
    }

    private function attachDeviceLogSpy(): TestHandler
    {
        $handler = new TestHandler();
        $logger = new Logger('device', [$handler]);
        Log::shouldReceive('channel')->with('device')->andReturn($logger);

        return $handler;
    }

    public function test_map_test_model_reads_snapshots_directly_without_querying_drugs(): void
    {
        $header = PatientHeader::create([
            'PatientId' => 'P-MAP-001',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
        ]);

        $test = PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'AMP',
            'DrugName' => 'Amphetamine',
            'CutOff' => 1000,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
        ]);

        $nullCutOffTest = PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'FEN',
            'DrugName' => 'Fentanyl',
            'CutOff' => null,
            'SoftwareResult' => '(+)Positive',
            'VisualResult' => null,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $mapped = PatientTestServiceFacade::mapTestModel($test);
        $mappedNull = PatientTestServiceFacade::mapTestModel($nullCutOffTest);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'mapTestModel must execute zero DB queries.');
        $this->assertArrayNotHasKey('drugId', $mapped);
        $this->assertSame('AMP', $mapped['substance']);
        $this->assertSame('AMP', $mapped['drugCode']);
        $this->assertSame('Amphetamine', $mapped['drugName']);
        $this->assertSame(1000, $mapped['cutOff']);

        $this->assertArrayNotHasKey('drugId', $mappedNull);
        $this->assertSame('Fentanyl', $mappedNull['drugName']);
        $this->assertNull($mappedNull['cutOff']);
    }

    public function test_no_n_plus_one_or_drugs_table_queries_across_patient_and_dashboard_services(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $header = PatientHeader::create([
                'PatientId' => "P-DASH-00{$i}",
                'DeviceId' => $this->device->id,
                'DeviceCode' => $this->device->device_code,
                'Status' => 'Imported',
                'IngestionSource' => 'excel',
            ]);

            PatientTest::create([
                'PatientHeaderId' => $header->Id,
                'Substance' => 'AMP',
                'DrugName' => 'Amphetamine',
                'CutOff' => 1000,
                'SoftwareResult' => '(-)Negative',
                'VisualResult' => '(-)Negative',
            ]);
            PatientTest::create([
                'PatientHeaderId' => $header->Id,
                'Substance' => 'FEN',
                'DrugName' => 'Fentanyl',
                'CutOff' => null,
                'SoftwareResult' => '(-)Negative',
                'VisualResult' => '(-)Negative',
            ]);
        }

        $services = [
            fn () => PatientHeaderServiceFacade::getPatients($this->adminUser),
            fn () => app(AdminDashboardService::class)->getRecentSystemOperations([]),
            fn () => app(EmployeeDashboardService::class)->getMyDeviceTests([$this->device->id], []),
            fn () => app(InspectorService::class)->getPendingQueue([], $this->inspectorUser, $this->location->id),
            fn () => app(MonitorService::class)->getTestOperations([]),
            fn () => app(SupervisorService::class)->getTestsByView([]),
        ];

        foreach ($services as $idx => $invoke) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $invoke();
            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            foreach ($queries as $q) {
                $this->assertStringNotContainsString(
                    'drugs',
                    strtolower((string) ($q['query'] ?? '')),
                    "Service index {$idx} must not query dbo.drugs when loading patient tests."
                );
            }
        }
    }

    public function test_excel_ingestion_populates_snapshots_for_valid_case_insensitive_null_and_zero_cut_offs(): void
    {
        $response = $this->postJson('/api/device/imports', [
            'device_id' => $this->device->id,
            'device_code' => $this->device->device_code,
            'file_name' => 'excel_snapshot.xlsx',
            'file_hash' => str_repeat('a', 64),
            'patient' => [
                'patient_id' => 'P-EXCEL-SNAP-001',
                'donor_id' => 'D-EXCEL-001',
            ],
            'tests' => [
                ['substance' => ' amp ', 'software_result' => '(-)Negative', 'visual_result' => '(-)Negative'],
                ['substance' => 'THC', 'software_result' => '(+)Positive', 'visual_result' => '(+)Positive'],
                ['substance' => 'FEN', 'software_result' => '(-)Negative', 'visual_result' => null],
                ['substance' => 'zro', 'software_result' => '(-)Negative', 'visual_result' => null],
            ],
        ]);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'tests_inserted' => 4,
            'ingestion_source' => 'excel',
        ]);

        $headerId = $response->json('patient_header_id');
        $header = PatientHeader::with('tests')->findOrFail($headerId);
        $mapped = PatientHeaderServiceFacade::mapPatientModel($header);
        $byCode = collect($mapped['tests'])->keyBy(fn (array $t): string => strtoupper($t['substance']));

        $this->assertSame('Amphetamine', $byCode['AMP']['drugName']);
        $this->assertSame(1000, $byCode['AMP']['cutOff']);
        $this->assertSame('Cannabinoid', $byCode['THC']['drugName']);
        $this->assertSame(50, $byCode['THC']['cutOff']);
        $this->assertSame('Fentanyl', $byCode['FEN']['drugName']);
        $this->assertNull($byCode['FEN']['cutOff']);
        $this->assertSame('Zero Cutoff Drug', $byCode['ZRO']['drugName']);
        $this->assertSame(0, $byCode['ZRO']['cutOff']);
    }

    public function test_direct_pdf_ingestion_populates_snapshots_with_pdf_attachment(): void
    {
        $pdfBytes = $this->makeValidPdfBytes('D600-PDF-SNAPSHOT-001');
        $fileHash = hash('sha256', $pdfBytes);

        $payload = [
            'device_id' => $this->device->id,
            'device_code' => $this->device->device_code,
            'file_name' => 'report_pdf_snapshot.pdf',
            'file_hash' => $fileHash,
            'patient' => [
                'patient_id' => 'P-PDF-SNAP-001',
            ],
            'tests' => [
                ['substance' => 'COC', 'software_result' => '(-)Negative', 'visual_result' => null],
                ['substance' => 'mdma', 'software_result' => '(+)Positive', 'visual_result' => null],
                ['substance' => 'FEN', 'software_result' => '(-)Negative', 'visual_result' => null],
            ],
        ];

        $response = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/api/device/imports', [
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                'report_pdf' => $this->makeUploadedPdf('report_pdf_snapshot.pdf', $pdfBytes),
            ]);

        $response->assertStatus(201)->assertJson([
            'success' => true,
            'tests_inserted' => 3,
            'ingestion_source' => 'pdf',
        ]);

        $headerId = $response->json('patient_header_id');
        $header = PatientHeader::with('tests', 'file')->findOrFail($headerId);
        $this->assertNotNull($header->file);

        $mapped = PatientHeaderServiceFacade::mapPatientModel($header);
        $byCode = collect($mapped['tests'])->keyBy(fn (array $t): string => strtoupper($t['substance']));

        $this->assertSame('Cocaine', $byCode['COC']['drugName']);
        $this->assertSame(300, $byCode['COC']['cutOff']);
        $this->assertSame('Methylenedioxymethamphetamine', $byCode['MDMA']['drugName']);
        $this->assertSame(500, $byCode['MDMA']['cutOff']);
        $this->assertSame('Fentanyl', $byCode['FEN']['drugName']);
        $this->assertNull($byCode['FEN']['cutOff']);
    }

    public function test_unknown_drug_code_is_explicitly_rejected_for_excel_and_pdf_with_zero_partial_writes_and_allows_retry(): void
    {
        $logSpy = $this->attachDeviceLogSpy();
        $pdfBytes = $this->makeValidPdfBytes('UNKNOWN-DRUG-PDF-001');
        $fileHash = hash('sha256', $pdfBytes);

        // 1. Excel import containing unknown code 'XYZ' must be rejected with 422
        $excelRes = $this->postJson('/api/device/imports', [
            'device_id' => $this->device->id,
            'device_code' => $this->device->device_code,
            'file_name' => 'unknown_excel.xlsx',
            'file_hash' => str_repeat('e', 64),
            'patient' => [
                'patient_id' => 'P-SENSITIVE-NO-LOG',
            ],
            'tests' => [
                ['substance' => 'AMP', 'software_result' => '(-)Negative', 'visual_result' => null],
                ['substance' => 'XYZ', 'software_result' => '(-)Negative', 'visual_result' => null],
            ],
        ]);

        $excelRes->assertStatus(422)
            ->assertJson([
                'success' => false,
                'code' => 'UNKNOWN_DRUG_CODE',
                'unknown_drug_codes' => ['XYZ'],
            ]);

        $this->assertDatabaseCount('PatientHeader', 0);
        $this->assertDatabaseCount('PatientTests', 0);

        // 2. Direct PDF import containing unknown code 'XYZ' must reject with 422 and store zero PDFs
        $pdfPayload = [
            'device_id' => $this->device->id,
            'device_code' => $this->device->device_code,
            'file_name' => 'unknown_pdf.pdf',
            'file_hash' => $fileHash,
            'patient' => [
                'patient_id' => 'P-PDF-UNKNOWN',
            ],
            'tests' => [
                ['substance' => 'AMP', 'software_result' => '(-)Negative', 'visual_result' => null],
                ['substance' => 'XYZ', 'software_result' => '(-)Negative', 'visual_result' => null],
            ],
        ];

        $pdfRes = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/api/device/imports', [
                'payload' => json_encode($pdfPayload, JSON_THROW_ON_ERROR),
                'report_pdf' => $this->makeUploadedPdf('unknown_pdf.pdf', $pdfBytes),
            ]);

        $pdfRes->assertStatus(422)
            ->assertJson([
                'success' => false,
                'code' => 'UNKNOWN_DRUG_CODE',
                'unknown_drug_codes' => ['XYZ'],
            ]);

        $this->assertDatabaseCount('PatientHeader', 0);
        $this->assertDatabaseCount('PatientTests', 0);
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], Storage::disk(TestAttachmentStorageService::DISK)->allFiles(TestAttachmentStorageService::DIRECTORY));

        // Verify sanitized log (no patient PII leaked)
        $records = $logSpy->getRecords();
        $this->assertNotEmpty($records);
        foreach ($records as $record) {
            $serialized = json_encode($record->toArray());
            $this->assertStringNotContainsString('P-SENSITIVE-NO-LOG', (string) $serialized);
            $this->assertStringNotContainsString('P-PDF-UNKNOWN', (string) $serialized);
        }

        // 3. Once Admin configures 'XYZ', retrying the exact same PDF succeeds cleanly
        Drug::create(['name' => 'Xylazine', 'code' => 'XYZ', 'cut_off' => 20]);

        $retryRes = $this->withHeaders(['Accept' => 'application/json'])
            ->post('/api/device/imports', [
                'payload' => json_encode($pdfPayload, JSON_THROW_ON_ERROR),
                'report_pdf' => $this->makeUploadedPdf('unknown_pdf.pdf', $pdfBytes),
            ]);

        $retryRes->assertStatus(201)->assertJson([
            'success' => true,
            'duplicate' => false,
            'tests_inserted' => 2,
        ]);

        $this->assertDatabaseHas('PatientTests', [
            'Substance' => 'XYZ',
            'DrugName' => 'Xylazine',
            'CutOff' => 20,
        ]);
    }

    public function test_duplicate_normalized_drug_configuration_triggers_integrity_error_with_zero_writes(): void
    {
        // SQLite's unique index on `code` is case-sensitive, letting us simulate a corrupt DB containing both 'AMP' and 'amp'
        DB::table('drugs')->insert([
            'name' => 'Conflicting Lowercase Amphetamine',
            'code' => 'amp',
            'cut_off' => 250,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->postJson('/api/device/imports', [
            'device_id' => $this->device->id,
            'device_code' => $this->device->device_code,
            'file_name' => 'integrity_err.xlsx',
            'file_hash' => str_repeat('c', 64),
            'patient' => [
                'patient_id' => 'P-INTEGRITY-001',
            ],
            'tests' => [
                ['substance' => 'AMP', 'software_result' => '(-)Negative', 'visual_result' => null],
            ],
        ]);

        $response->assertStatus(500)
            ->assertJson([
                'success' => false,
                'code' => 'DRUG_CONFIGURATION_INTEGRITY_ERROR',
                'duplicate_drug_codes' => ['AMP'],
            ]);

        $this->assertDatabaseCount('PatientHeader', 0);
        $this->assertDatabaseCount('PatientTests', 0);
    }
}
