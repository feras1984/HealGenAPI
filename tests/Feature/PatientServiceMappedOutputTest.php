<?php

namespace Tests\Feature;

use App\Jobs\SendPatientToHISJob;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\Drug;
use App\Models\Location;
use App\Models\PatientHeader;
use App\Models\PatientTest;
use App\Services\HISService;
use App\Services\HL7Service;
use App\Services\PatientService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PatientServiceMappedOutputTest extends TestCase
{
    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
            'services.his.api_key' => 'test-his-api-key',
            'services.his.base_url' => 'https://his.example.test',
        ]);
        DB::purge();
        DB::statement('PRAGMA foreign_keys = ON');

        $this->createSchema();
        $this->seedDevice();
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
            $table->dateTime('ProcessedAt')->nullable();
            $table->string('Status')->default('Imported');
            $table->string('FileHash')->nullable();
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
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_type')->nullable();
            $table->integer('order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_image')->default(false);
            $table->boolean('is_cover')->default(false);
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    private function seedDevice(): void
    {
        $location = Location::create([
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
            'location_id' => $location->id,
            'device_type_id' => $deviceType->id,
            'name' => 'HealGen D600 - HC01',
            'device_code' => 'D600-HC-001',
            'is_active' => true,
        ]);
    }

    public function test_patient_service_methods_return_patient_header_and_patient_test_mapped_models(): void
    {
        $header = PatientHeader::create([
            'PatientId' => 'P-HIS-100',
            'DonorId' => 'D-HIS-100',
            'CollectionSite' => 'Clinic A',
            'CupLotNumber' => 'LOT-A',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
            'CreatedAt' => '2026-12-10 08:30:00',
            'UpdatedAt' => '2026-12-10 08:30:00',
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
            'Substance' => 'THC',
            'DrugName' => 'Cannabinoid',
            'CutOff' => 50,
            'SoftwareResult' => '(+)Positive',
            'VisualResult' => '(+)Positive',
        ]);
        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'FEN',
            'DrugName' => null,
            'CutOff' => null,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
        ]);

        // Confirmed record must be excluded from getPendingPatients()
        PatientHeader::create([
            'PatientId' => 'P-HIS-CONFIRMED',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Confirmed',
            'IngestionSource' => 'pdf',
        ]);

        // Direct no-arg instantiation must work (used by HISService)
        $service = new PatientService();

        // 1. getPendingPatients() returns legacy DB PatientHeader rows without extra nested details
        $pending = $service->getPendingPatients(['patient_id' => 'P-HIS-100'], 25);
        $this->assertSame(1, $pending->total());
        $first = $pending->items()[0];
        $this->assertIsObject($first);
        $this->assertSame($header->Id, (int) $first->Id);
        $this->assertSame('P-HIS-100', $first->PatientId);
        $this->assertSame('D-HIS-100', $first->DonorId);
        $this->assertSame('Imported', $first->Status);
        $this->assertObjectNotHasProperty('tests', $first);
        $this->assertObjectNotHasProperty('device', $first);

        // 2. getPatientById() returns legacy DB PatientHeader row without extra nested details
        $byId = $service->getPatientById($header->Id);
        $this->assertIsObject($byId);
        $this->assertSame('P-HIS-100', $byId->PatientId);
        $this->assertSame('D600-HC-001', $byId->DeviceCode);
        $this->assertObjectNotHasProperty('tests', $byId);
        $this->assertNull($service->getPatientById(999999));

        // 3. getPatientTests() with query count check (1 query: PatientTests only, zero drugs query)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $tests = $service->getPatientTests($header->Id);
        $testQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $testQueries, 'getPatientTests must execute exactly 1 query (PatientTests only, zero drugs lookup).');
        $this->assertCount(3, $tests);
        $this->assertArrayNotHasKey('drugId', $tests[0]);
        $this->assertSame('AMP', $tests[0]['drugCode']);
        $this->assertSame('Amphetamine', $tests[0]['drugName']);
        $this->assertSame(1000, $tests[0]['cutOff']);
        $this->assertSame('FEN', $tests[2]['drugCode']);
        $this->assertNull($tests[2]['drugName']);
        $this->assertNull($tests[2]['cutOff']);
    }

    public function test_get_pending_patients_avoids_n_plus_one_queries(): void
    {
        $sampleDrugs = [
            ['code' => 'AMP', 'name' => 'Amphetamine', 'cut_off' => 1000],
            ['code' => 'THC', 'name' => 'Cannabinoid', 'cut_off' => 50],
            ['code' => 'COC', 'name' => 'Cocaine', 'cut_off' => 300],
        ];
        $service = app(PatientService::class);

        $h1 = PatientHeader::create([
            'PatientId' => 'P-N1-A',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
        ]);
        foreach (array_slice($sampleDrugs, 0, 2) as $drug) {
            PatientTest::create([
                'PatientHeaderId' => $h1->Id,
                'Substance' => $drug['code'],
                'DrugName' => $drug['name'],
                'CutOff' => $drug['cut_off'],
                'SoftwareResult' => '(-)Negative',
                'VisualResult' => '(-)Negative',
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->getPendingPatients([], 50);
        $baselineQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (['P-N1-B', 'P-N1-C'] as $code) {
            $h = PatientHeader::create([
                'PatientId' => $code,
                'DeviceId' => $this->device->id,
                'DeviceCode' => $this->device->device_code,
                'Status' => 'FailedToSend',
                'IngestionSource' => 'pdf',
            ]);
            foreach ($sampleDrugs as $drug) {
                PatientTest::create([
                    'PatientHeaderId' => $h->Id,
                    'Substance' => $drug['code'],
                    'DrugName' => $drug['name'],
                    'CutOff' => $drug['cut_off'],
                    'SoftwareResult' => '(-)Negative',
                    'VisualResult' => '(-)Negative',
                ]);
            }
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $page = $service->getPendingPatients([], 50);
        $scaledQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(3, $page->total());
        $this->assertSame($baselineQueries, $scaledQueries, 'getPendingPatients must not introduce N+1 queries.');
    }

    public function test_his_endpoints_return_mapped_patient_and_test_models(): void
    {
        $header = PatientHeader::create([
            'PatientId' => 'P-API-777',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
        ]);

        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'COC',
            'DrugName' => 'Cocaine',
            'CutOff' => 300,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
        ]);

        $headers = ['X-API-Key' => 'test-his-api-key'];

        $this->withHeaders($headers)
            ->getJson('/api/his/patients/pending')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.data.0.PatientId', 'P-API-777')
            ->assertJsonMissingPath('data.data.0.tests');

        $this->withHeaders($headers)
            ->getJson("/api/his/patients/{$header->Id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.PatientId', 'P-API-777')
            ->assertJsonMissingPath('data.tests');

        $this->withHeaders($headers)
            ->getJson("/api/his/patients/{$header->Id}/tests")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.substance', 'COC')
            ->assertJsonPath('data.0.drugCode', 'COC')
            ->assertJsonPath('data.0.drugName', 'Cocaine')
            ->assertJsonPath('data.0.cutOff', 300);
    }

    public function test_hl7_service_and_his_dispatch_remain_fully_compatible_with_mapped_and_legacy_shapes(): void
    {
        $header = PatientHeader::create([
            'PatientId' => 'P-HL7-555',
            'DeviceId' => $this->device->id,
            'DeviceCode' => $this->device->device_code,
            'Status' => 'Confirmed',
            'IngestionSource' => 'excel',
        ]);

        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'BUP',
            'DrugName' => 'Buprenorphine',
            'CutOff' => 5,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
        ]);

        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'FEN',
            'DrugName' => null,
            'CutOff' => null,
            'SoftwareResult' => '(+)Positive',
            'VisualResult' => '(+)Positive',
        ]);

        $patientService = new PatientService();
        $hl7Service = new HL7Service();

        $hisData = $patientService->getPatientForHIS($header->Id);
        $this->assertNotNull($hisData);
        $this->assertSame('P-HL7-555', $hisData['patient']['PatientId']);
        $this->assertCount(2, $hisData['tests']);

        $hl7FromMapped = $hl7Service->buildMessage($hisData['patient'], $hisData['tests']);
        $this->assertStringContainsString('PID|||P-HL7-555||', $hl7FromMapped);
        $this->assertStringContainsString('OBX|1|ST|BUP||(-)Negative', $hl7FromMapped);
        $this->assertStringContainsString('OBX|2|ST|FEN||(+)Positive', $hl7FromMapped);

        // Legacy PascalCase/object input backward compatibility
        $hl7FromLegacy = $hl7Service->buildMessage(
            ['PatientId' => 'P-LEGACY-1', 'PatientName' => 'John'],
            [(object) ['Substance' => 'AMP', 'SoftwareResult' => 'Negative']]
        );
        $this->assertStringContainsString('PID|||P-LEGACY-1||John', $hl7FromLegacy);
        $this->assertStringContainsString('OBX|1|ST|AMP||Negative', $hl7FromLegacy);

        // End-to-end SendPatientToHISJob + HISService execution
        Http::fake([
            'https://his.example.test/hl7' => Http::response('MSA|AA|1001', 200),
        ]);

        $job = new SendPatientToHISJob($header->Id);
        $job->handle($patientService, $hl7Service, new HISService());

        $this->assertSame('SentToHIS', DB::table('PatientHeader')->where('Id', $header->Id)->value('Status'));
    }
}
