<?php

namespace Tests\Feature;

use App\Models\Drug;
use App\Models\PatientHeader;
use App\Models\PatientTest;
use App\Services\PatientService\PatientTestDrugBackfillService;
use Database\Seeders\DrugSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DrugsMasterTableMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
        ]);
        DB::purge();
        DB::statement('PRAGMA foreign_keys = ON');
    }

    private function createLegacyPatientTables(): void
    {
        Schema::create('PatientHeader', function (Blueprint $table) {
            $table->increments('Id');
            $table->string('PatientId');
            $table->string('Status')->default('Imported');
            $table->string('IngestionSource', 20)->default('excel');
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
        });

        Schema::create('PatientTests', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('PatientHeaderId');
            $table->string('Substance', 100);
            $table->string('SoftwareResult', 255)->nullable();
            $table->string('VisualResult', 255)->nullable();
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
        });
    }

    public function test_drugs_migration_creates_table_populates_16_master_drugs_and_enforces_unique_code(): void
    {
        $migration = require database_path('migrations/2026_12_12_000001_create_drugs_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasTable('drugs'));
        $this->assertTrue(Schema::hasColumns('drugs', ['id', 'name', 'code', 'cut_off', 'created_at', 'updated_at']));
        $this->assertSame(16, Drug::count());

        $expected = [
            'AMP' => ['Amphetamine', 1000],
            'MTH' => ['Methamphetamine', 1000],
            'BAR' => ['Barbiturate', 300],
            'BUP' => ['Buprenorphine', 5],
            'BZO' => ['Benzodiazepine', 300],
            'COC' => ['Cocaine', 300],
            'K3' => ['AB PINACA', 10],
            'KET' => ['Ketamine', 100],
            'MTD' => ['Methadone', 300],
            'OPI' => ['Opiate', 300],
            'PGB' => ['Pregabalin', 500],
            'THC' => ['Cannabinoid', 50],
            'TRA' => ['Tramadol', 300],
            'PCP' => ['Phencyclidine', 25],
            'MDMA' => ['Methylenedioxymethamphetamine', 500],
            'K2' => ['Synthetic Cannabinoids (Spice)', 25],
        ];

        foreach ($expected as $code => [$name, $cutOff]) {
            $drug = Drug::where('code', $code)->first();
            $this->assertNotNull($drug, "Missing master drug code: {$code}");
            $this->assertSame($name, $drug->name);
            $this->assertSame($cutOff, $drug->cut_off);
            $this->assertIsInt($drug->cut_off);
        }

        // Duplicate code must violate unique constraint
        $this->expectException(QueryException::class);
        DB::table('drugs')->insert([
            'name' => 'Duplicate Amphetamine',
            'code' => 'AMP',
            'cut_off' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_drug_seeder_is_idempotent_and_preserves_ids(): void
    {
        $migration = require database_path('migrations/2026_12_12_000001_create_drugs_table.php');
        $migration->up();

        $originalIds = Drug::orderBy('code')->pluck('id', 'code')->all();

        $stats = DrugSeeder::seedMasterDrugs();
        $this->assertSame(0, $stats['inserted']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(16, $stats['unchanged']);
        $this->assertSame(16, Drug::count());

        // Also run via Artisan seeder invocation
        $this->artisan('db:seed', ['--class' => DrugSeeder::class])->assertSuccessful();
        $this->assertSame(16, Drug::count());
        $this->assertSame($originalIds, Drug::orderBy('code')->pluck('id', 'code')->all());
    }

    public function test_patient_tests_drug_id_migration_backfills_known_codes_preserves_unmatched_and_rolls_back_cleanly(): void
    {
        $this->createLegacyPatientTables();

        $headerId = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-HIST-001',
            'Status' => 'Confirmed',
            'IngestionSource' => 'excel',
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        // Seed historical PatientTests including matched, trimmed/case variant, and unmatched codes
        $ampId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'AMP',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => now(),
        ]);
        $thcLowerId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => ' thc ',
            'SoftwareResult' => '(+)Positive',
            'VisualResult' => '(+)Positive',
            'CreatedAt' => now(),
        ]);
        $k2Id = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'K2',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => now(),
        ]);
        $fenId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'FEN',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => now(),
        ]);
        $metId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'MET',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => now(),
        ]);
        $mopId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'MOP',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => now(),
        ]);
        $emptyId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => '   ',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => now(),
        ]);

        $drugsMigration = require database_path('migrations/2026_12_12_000001_create_drugs_table.php');
        $drugsMigration->up();

        $linkMigration = require database_path('migrations/2026_12_12_000002_add_drug_id_to_patient_tests_table.php');
        $linkMigration->up();

        $this->assertTrue(Schema::hasColumn('PatientTests', 'DrugId'));
        $this->assertSame(7, DB::table('PatientTests')->count());

        $ampDrug = Drug::where('code', 'AMP')->firstOrFail();
        $thcDrug = Drug::where('code', 'THC')->firstOrFail();
        $k2Drug = Drug::where('code', 'K2')->firstOrFail();

        // Matched rows linked accurately without altering Substance
        $this->assertSame($ampDrug->id, (int) DB::table('PatientTests')->where('Id', $ampId)->value('DrugId'));
        $this->assertSame('AMP', DB::table('PatientTests')->where('Id', $ampId)->value('Substance'));

        $this->assertSame($thcDrug->id, (int) DB::table('PatientTests')->where('Id', $thcLowerId)->value('DrugId'));
        $this->assertSame(' thc ', DB::table('PatientTests')->where('Id', $thcLowerId)->value('Substance'));

        $this->assertSame($k2Drug->id, (int) DB::table('PatientTests')->where('Id', $k2Id)->value('DrugId'));

        // Unmatched rows preserved with DrugId = NULL and never assigned arbitrary DrugIds
        $this->assertNull(DB::table('PatientTests')->where('Id', $fenId)->value('DrugId'));
        $this->assertSame('FEN', DB::table('PatientTests')->where('Id', $fenId)->value('Substance'));

        $this->assertNull(DB::table('PatientTests')->where('Id', $metId)->value('DrugId'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $mopId)->value('DrugId'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $emptyId)->value('DrugId'));

        // Verify Eloquent relationships both ways
        $ampTest = PatientTest::with('drug')->findOrFail($ampId);
        $this->assertNotNull($ampTest->drug);
        $this->assertSame('Amphetamine', $ampTest->drug->name);
        $this->assertSame(1000, $ampTest->drug->cut_off);
        $this->assertCount(1, $ampDrug->patientTests);
        $this->assertSame($ampId, $ampDrug->patientTests->first()->Id);

        $fenTest = PatientTest::with('drug')->findOrFail($fenId);
        $this->assertNull($fenTest->DrugId);
        $this->assertNull($fenTest->drug);

        // Verify rollback drops DrugId and drugs cleanly while preserving all 7 PatientTests rows & Substance
        $linkMigration->down();
        $this->assertFalse(Schema::hasColumn('PatientTests', 'DrugId'));
        $this->assertSame(7, DB::table('PatientTests')->count());
        $this->assertSame('AMP', DB::table('PatientTests')->where('Id', $ampId)->value('Substance'));
        $this->assertSame('FEN', DB::table('PatientTests')->where('Id', $fenId)->value('Substance'));

        $drugsMigration->down();
        $this->assertFalse(Schema::hasTable('drugs'));
    }

    public function test_backfill_service_and_command_support_dry_run_and_idempotent_reexecution(): void
    {
        $this->createLegacyPatientTables();

        $drugsMigration = require database_path('migrations/2026_12_12_000001_create_drugs_table.php');
        $drugsMigration->up();

        $linkMigration = require database_path('migrations/2026_12_12_000002_add_drug_id_to_patient_tests_table.php');
        $linkMigration->up();

        $header = PatientHeader::create([
            'PatientId' => 'P-CMD-001',
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        // Insert unmapped rows after migration to simulate future backfill run
        $cocId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'COC',
            'DrugId' => null,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => now(),
        ]);
        $fenId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'FEN',
            'DrugId' => null,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => now(),
        ]);

        // Dry run must NOT modify any rows
        $service = app(PatientTestDrugBackfillService::class);
        $preview = $service->backfill(true);
        $this->assertTrue($preview['dryRun']);
        $this->assertSame(2, $preview['totalRecords']);
        $this->assertSame(0, $preview['alreadyMapped']);
        $this->assertSame(1, $preview['newlyMapped']);
        $this->assertSame(1, $preview['unmatchedCount']);
        $this->assertSame(['FEN' => 1], $preview['unmatchedCodes']);
        $this->assertNull(DB::table('PatientTests')->where('Id', $cocId)->value('DrugId'));

        $this->artisan('patient-tests:backfill-drug-ids', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull(DB::table('PatientTests')->where('Id', $cocId)->value('DrugId'));

        // Live command updates COC and leaves FEN NULL
        $this->artisan('patient-tests:backfill-drug-ids')->assertSuccessful();
        $cocDrug = Drug::where('code', 'COC')->firstOrFail();
        $this->assertSame($cocDrug->id, (int) DB::table('PatientTests')->where('Id', $cocId)->value('DrugId'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $fenId)->value('DrugId'));

        // Re-running is idempotent: 0 newly mapped, 1 already mapped, 1 unmatched
        $secondRun = $service->backfill(false);
        $this->assertSame(1, $secondRun['alreadyMapped']);
        $this->assertSame(0, $secondRun['newlyMapped']);
        $this->assertSame(1, $secondRun['totalMapped']);
        $this->assertSame(1, $secondRun['unmatchedCount']);
        $this->assertSame(['FEN' => 1], $secondRun['unmatchedCodes']);
    }

    public function test_foreign_key_integrity_enforced_and_deleting_drug_nulls_drug_id_without_deleting_patient_test(): void
    {
        $this->createLegacyPatientTables();

        $drugsMigration = require database_path('migrations/2026_12_12_000001_create_drugs_table.php');
        $drugsMigration->up();

        $linkMigration = require database_path('migrations/2026_12_12_000002_add_drug_id_to_patient_tests_table.php');
        $linkMigration->up();

        $header = PatientHeader::create([
            'PatientId' => 'P-FK-001',
            'Status' => 'Imported',
            'IngestionSource' => 'excel',
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        $bupDrug = Drug::where('code', 'BUP')->firstOrFail();

        $test = PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'DrugId' => $bupDrug->id,
            'Substance' => 'BUP',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
        ]);

        // Deleting referenced drug sets DrugId to NULL without deleting PatientTests row
        $bupDrug->delete();
        $test->refresh();
        $this->assertNull($test->DrugId);
        $this->assertSame('BUP', $test->Substance);

        // Inserting invalid DrugId fails FK constraint
        $this->expectException(QueryException::class);
        PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'DrugId' => 999999,
            'Substance' => 'BUP',
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
        ]);
    }
}
