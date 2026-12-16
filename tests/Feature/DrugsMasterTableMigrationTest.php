<?php

namespace Tests\Feature;

use App\Models\Drug;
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

    public function test_drugs_migration_creates_empty_table_enforces_unique_code_and_allows_null_or_zero_cut_off(): void
    {
        $migration = require database_path('migrations/2026_12_15_000001_configure_drugs_table_schema.php');
        $migration->up();

        $this->assertTrue(Schema::hasTable('drugs'));
        $this->assertTrue(Schema::hasColumns('drugs', ['id', 'name', 'code', 'cut_off', 'created_at', 'updated_at']));
        // Must initially be completely empty (zero default seeded records)
        $this->assertSame(0, Drug::count());

        // Valid insert with positive cut_off, zero cut_off, and NULL cut_off
        DB::table('drugs')->insert([
            [
                'name' => 'Amphetamine',
                'code' => 'AMP',
                'cut_off' => 1000,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Pending Drug',
                'code' => 'PND',
                'cut_off' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Zero Threshold Drug',
                'code' => 'ZRO',
                'cut_off' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $pending = Drug::where('code', 'PND')->firstOrFail();
        $this->assertNull($pending->cut_off);

        $zero = Drug::where('code', 'ZRO')->firstOrFail();
        $this->assertSame(0, $zero->cut_off);

        // Duplicate code must violate unique constraint
        $this->expectException(QueryException::class);
        DB::table('drugs')->insert([
            'name' => 'Duplicate Amphetamine',
            'code' => 'AMP',
            'cut_off' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_fresh_2026_12_12_drugs_migration_also_creates_empty_table_with_nullable_cut_off(): void
    {
        $legacyDrugsMigration = require database_path('migrations/2026_12_12_000001_create_drugs_table.php');
        $legacyDrugsMigration->up();

        $this->assertTrue(Schema::hasTable('drugs'));
        $this->assertSame(0, Drug::count());

        $drug = Drug::create([
            'name' => 'Unconfirmed Substance',
            'code' => 'UNC',
            'cut_off' => null,
        ]);

        $this->assertNull($drug->fresh()->cut_off);
    }

    public function test_existing_drugs_table_with_non_null_cut_off_is_altered_to_nullable_without_seeding(): void
    {
        Schema::create('drugs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->unique('uq_drugs_code');
            $table->unsignedInteger('cut_off');
            $table->timestamps();
        });

        DB::table('drugs')->insert([
            'name' => 'Existing Centre Drug',
            'code' => 'AMP',
            'cut_off' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_15_000001_configure_drugs_table_schema.php');
        $migration->up();

        // Preserves existing row and does not insert defaults
        $this->assertSame(1, Drug::count());

        // Now accepts NULL cut_off
        DB::table('drugs')->insert([
            'name' => 'New Unconfirmed Drug',
            'code' => 'NEW',
            'cut_off' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertNull(Drug::where('code', 'NEW')->firstOrFail()->cut_off);
    }

    public function test_patient_tests_snapshot_migration_and_drug_id_removal_preserve_historical_rows_and_roll_back(): void
    {
        $this->createLegacyPatientTables();

        // Simulate an existing Centre database that previously ran the 2026_12_12 migrations
        $legacyDrugsMigration = require database_path('migrations/2026_12_12_000001_create_drugs_table.php');
        $legacyDrugsMigration->up();
        $legacyDrugIdMigration = require database_path('migrations/2026_12_12_000002_add_drug_id_to_patient_tests_table.php');
        $legacyDrugIdMigration->up();

        $ampId = DB::table('drugs')->insertGetId([
            'name' => 'Amphetamine',
            'code' => 'AMP',
            'cut_off' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headerId = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-HIST-001',
            'Status' => 'Confirmed',
            'IngestionSource' => 'excel',
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ]);

        DB::table('PatientTests')->insert([
            [
                'PatientHeaderId' => $headerId,
                'DrugId' => $ampId,
                'Substance' => 'AMP',
                'SoftwareResult' => '(-)Negative',
                'VisualResult' => '(-)Negative',
                'CreatedAt' => now(),
                'UpdatedAt' => now(),
            ],
            [
                'PatientHeaderId' => $headerId,
                'DrugId' => null,
                'Substance' => 'MET',
                'SoftwareResult' => '(+)Positive',
                'VisualResult' => '(+)Positive',
                'CreatedAt' => now(),
                'UpdatedAt' => now(),
            ],
        ]);

        // Run Wave 3.1, 3.2, 3.3 migrations in sequence
        $m1 = require database_path('migrations/2026_12_15_000001_configure_drugs_table_schema.php');
        $m2 = require database_path('migrations/2026_12_15_000002_add_drug_snapshot_columns_to_patient_tests_table.php');
        $m3 = require database_path('migrations/2026_12_15_000003_drop_drug_id_from_patient_tests_table.php');

        $m1->up();
        $m2->up();
        $m3->up();

        $this->assertTrue(Schema::hasColumn('PatientTests', 'DrugName'));
        $this->assertTrue(Schema::hasColumn('PatientTests', 'CutOff'));
        $this->assertFalse(Schema::hasColumn('PatientTests', 'DrugId'));

        // Verify all historical rows are preserved untouched and NOT backfilled from dbo.drugs
        $rows = DB::table('PatientTests')->orderBy('Id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('AMP', $rows[0]->Substance);
        $this->assertNull($rows[0]->DrugName);
        $this->assertNull($rows[0]->CutOff);
        $this->assertSame('(-)Negative', $rows[0]->SoftwareResult);
        $this->assertSame('MET', $rows[1]->Substance);
        $this->assertNull($rows[1]->DrugName);
        $this->assertNull($rows[1]->CutOff);

        // Verify no FK or index remains for DrugId on SQLite
        $fks = DB::select("PRAGMA foreign_key_list('PatientTests')");
        foreach ($fks as $fk) {
            $this->assertNotSame('DrugId', $fk->from ?? null);
        }

        // Verify rollback restores DrugId and removes DrugName/CutOff without losing rows
        $m3->down();
        $this->assertTrue(Schema::hasColumn('PatientTests', 'DrugId'));
        $m2->down();
        $this->assertFalse(Schema::hasColumn('PatientTests', 'DrugName'));
        $this->assertFalse(Schema::hasColumn('PatientTests', 'CutOff'));
        $this->assertSame(2, DB::table('PatientTests')->count());
    }
}
