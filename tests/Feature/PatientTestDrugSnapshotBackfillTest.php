<?php

namespace Tests\Feature;

use App\Exceptions\DrugConfigurationIntegrityException;
use App\Models\Drug;
use App\Services\PatientService\PatientTestDrugSnapshotBackfillService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PatientTestDrugSnapshotBackfillTest extends TestCase
{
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
    }

    private function createSchema(): void
    {
        Schema::create('drugs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->unique('uq_drugs_code');
            $table->integer('cut_off')->nullable();
            $table->timestamps();
        });

        Schema::create('PatientHeader', function (Blueprint $table) {
            $table->increments('Id');
            $table->string('PatientId');
            $table->string('Status')->default('Confirmed');
            $table->string('IngestionSource', 20)->default('excel');
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
        });

        Schema::create('PatientTests', function (Blueprint $table) {
            $table->increments('Id');
            $table->unsignedInteger('PatientHeaderId');
            $table->string('Substance', 100)->nullable();
            $table->string('DrugName', 150)->nullable();
            $table->integer('CutOff')->nullable();
            $table->string('SoftwareResult', 255)->nullable();
            $table->string('VisualResult', 255)->nullable();
            $table->dateTime('CreatedAt')->nullable();
            $table->dateTime('UpdatedAt')->nullable();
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
    }

    private function seedConfiguredDrugs(): void
    {
        Drug::create(['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000]);
        Drug::create(['name' => 'Cannabinoid', 'code' => 'THC', 'cut_off' => 50]);
        Drug::create(['name' => 'Fentanyl', 'code' => 'FEN', 'cut_off' => null]);
        Drug::create(['name' => 'Zero Threshold Drug', 'code' => 'ZRO', 'cut_off' => 0]);
    }

    public function test_dry_run_previews_without_modifying_records_and_live_run_is_idempotent(): void
    {
        $this->seedConfiguredDrugs();

        $headerId = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-BACKFILL-01',
            'CreatedAt' => '2026-12-01 09:00:00',
            'UpdatedAt' => '2026-12-01 09:00:00',
        ]);

        // 1. Legacy rows with DrugName = NULL (including whitespace & lowercase, null cut_off, zero cut_off, unknown, empty)
        $ampLegacyId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => '  amp  ',
            'DrugName' => null,
            'CutOff' => null,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => '2026-12-01 09:00:00',
            'UpdatedAt' => '2026-12-01 09:00:00',
        ]);

        $fenLegacyId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'FEN',
            'DrugName' => null,
            'CutOff' => null,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => null,
            'CreatedAt' => '2026-12-01 09:00:00',
            'UpdatedAt' => '2026-12-01 09:00:00',
        ]);

        $zroLegacyId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'zro',
            'DrugName' => null,
            'CutOff' => null,
            'SoftwareResult' => '(+)Positive',
            'VisualResult' => '(+)Positive',
            'CreatedAt' => '2026-12-01 09:00:00',
            'UpdatedAt' => '2026-12-01 09:00:00',
        ]);

        $unknownId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'UNKNOWN_XYZ',
            'DrugName' => null,
            'CutOff' => null,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => null,
            'CreatedAt' => '2026-12-01 09:00:00',
            'UpdatedAt' => '2026-12-01 09:00:00',
        ]);

        $nullSubId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => null,
            'DrugName' => null,
            'CutOff' => null,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => null,
            'CreatedAt' => '2026-12-01 09:00:00',
            'UpdatedAt' => '2026-12-01 09:00:00',
        ]);

        // 2. Existing already-snapshotted rows MUST NOT be overwritten
        $existingHistoricalSnapshotId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'AMP',
            'DrugName' => 'Amphetamine Historical Old',
            'CutOff' => 500,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => '2026-12-10 09:00:00',
            'UpdatedAt' => '2026-12-10 09:00:00',
        ]);

        // Newly ingested row whose CutOff was legitimately NULL at ingestion time (DrugName IS NOT NULL)
        $existingNullCutOffSnapshotId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'THC',
            'DrugName' => 'Cannabinoid (Unconfirmed Cutoff)',
            'CutOff' => null,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
            'CreatedAt' => '2026-12-15 10:00:00',
            'UpdatedAt' => '2026-12-15 10:00:00',
        ]);

        // Dry run via Artisan command
        $this->artisan('patient-tests:backfill-drug-snapshots', ['--dry-run' => true])
            ->expectsOutputToContain('DRY RUN MODE')
            ->expectsOutputToContain('UNKNOWN_XYZ')
            ->assertSuccessful();

        // Verify zero modifications happened in dry-run
        $this->assertNull(DB::table('PatientTests')->where('Id', $ampLegacyId)->value('DrugName'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $fenLegacyId)->value('DrugName'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $zroLegacyId)->value('DrugName'));

        // Live run via Artisan command
        $this->artisan('patient-tests:backfill-drug-snapshots')
            ->expectsOutputToContain('Live Execution')
            ->expectsOutputToContain('UNKNOWN_XYZ')
            ->assertSuccessful();

        // Verify legacy matched rows updated accurately while preserving original timestamps & Substance
        $ampRow = DB::table('PatientTests')->where('Id', $ampLegacyId)->first();
        $this->assertSame('  amp  ', $ampRow->Substance);
        $this->assertSame('Amphetamine', $ampRow->DrugName);
        $this->assertSame(1000, (int) $ampRow->CutOff);
        $this->assertSame('2026-12-01 09:00:00', $ampRow->UpdatedAt);

        $fenRow = DB::table('PatientTests')->where('Id', $fenLegacyId)->first();
        $this->assertSame('Fentanyl', $fenRow->DrugName);
        $this->assertNull($fenRow->CutOff);

        $zroRow = DB::table('PatientTests')->where('Id', $zroLegacyId)->first();
        $this->assertSame('Zero Threshold Drug', $zroRow->DrugName);
        $this->assertSame(0, (int) $zroRow->CutOff);

        // Verify unmatched and NULL substance rows remain NULL
        $this->assertNull(DB::table('PatientTests')->where('Id', $unknownId)->value('DrugName'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $unknownId)->value('CutOff'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $nullSubId)->value('DrugName'));

        // Verify existing snapshots were NEVER overwritten
        $histRow = DB::table('PatientTests')->where('Id', $existingHistoricalSnapshotId)->first();
        $this->assertSame('Amphetamine Historical Old', $histRow->DrugName);
        $this->assertSame(500, (int) $histRow->CutOff);

        $nullCutSnapshot = DB::table('PatientTests')->where('Id', $existingNullCutOffSnapshotId)->first();
        $this->assertSame('Cannabinoid (Unconfirmed Cutoff)', $nullCutSnapshot->DrugName);
        $this->assertNull($nullCutSnapshot->CutOff);

        // Verify audit log written
        $this->assertDatabaseHas('system_audit_logs', [
            'action' => 'PATIENT_TESTS_DRUG_SNAPSHOTS_BACKFILLED',
            'entity_type' => 'PatientTests',
        ]);

        // Re-running live backfill is strictly idempotent (0 rows updated)
        $service = app(PatientTestDrugSnapshotBackfillService::class);
        $secondStats = $service->backfill(false);
        $this->assertSame(0, $secondStats['newlyUpdated']);
        $this->assertSame(5, $secondStats['totalPopulated']);
        $this->assertSame(2, $secondStats['unmatchedCount']);
    }

    public function test_before_and_max_id_filters_strictly_scope_backfill(): void
    {
        $this->seedConfiguredDrugs();

        $headerId = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-SCOPE-01',
            'CreatedAt' => '2026-12-01 08:00:00',
        ]);

        $oldRowId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'AMP',
            'DrugName' => null,
            'CutOff' => null,
            'CreatedAt' => '2026-12-10 12:00:00',
        ]);

        $midRowId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'THC',
            'DrugName' => null,
            'CutOff' => null,
            'CreatedAt' => '2026-12-14 12:00:00',
        ]);

        $newRowId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'AMP',
            'DrugName' => null,
            'CutOff' => null,
            'CreatedAt' => '2026-12-16 12:00:00',
        ]);

        // Backfill only rows with CreatedAt < 2026-12-15 and Id <= $oldRowId
        $this->artisan('patient-tests:backfill-drug-snapshots', [
            '--before' => '2026-12-15 00:00:00',
            '--max-id' => (string) $oldRowId,
        ])->assertSuccessful();

        $this->assertSame('Amphetamine', DB::table('PatientTests')->where('Id', $oldRowId)->value('DrugName'));
        $this->assertSame(1000, (int) DB::table('PatientTests')->where('Id', $oldRowId)->value('CutOff'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $midRowId)->value('DrugName'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $newRowId)->value('DrugName'));

        // Now backfill with --before only (should update $midRowId, skip $newRowId)
        $this->artisan('patient-tests:backfill-drug-snapshots', [
            '--before' => '2026-12-15 00:00:00',
        ])->assertSuccessful();

        $this->assertSame('Cannabinoid', DB::table('PatientTests')->where('Id', $midRowId)->value('DrugName'));
        $this->assertSame(50, (int) DB::table('PatientTests')->where('Id', $midRowId)->value('CutOff'));
        $this->assertNull(DB::table('PatientTests')->where('Id', $newRowId)->value('DrugName'));
    }

    public function test_aborts_cleanly_when_drugs_table_is_empty_or_has_duplicate_normalized_codes(): void
    {
        $headerId = DB::table('PatientHeader')->insertGetId([
            'PatientId' => 'P-ERR-01',
        ]);
        $testId = DB::table('PatientTests')->insertGetId([
            'PatientHeaderId' => $headerId,
            'Substance' => 'AMP',
            'DrugName' => null,
            'CutOff' => null,
        ]);

        // 1. Empty drugs table must fail cleanly
        $this->artisan('patient-tests:backfill-drug-snapshots')
            ->expectsOutputToContain('drugs table is empty')
            ->assertFailed();

        $this->assertNull(DB::table('PatientTests')->where('Id', $testId)->value('DrugName'));

        // 2. Duplicate normalized codes ('AMP' and 'amp') must throw integrity exception & fail cleanly
        DB::table('drugs')->insert([
            ['name' => 'Amphetamine A', 'code' => 'AMP', 'cut_off' => 1000, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Amphetamine B', 'code' => 'amp', 'cut_off' => 500, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->artisan('patient-tests:backfill-drug-snapshots')
            ->expectsOutputToContain('Drug configuration integrity error')
            ->assertFailed();

        $this->assertNull(DB::table('PatientTests')->where('Id', $testId)->value('DrugName'));

        $this->expectException(DrugConfigurationIntegrityException::class);
        app(PatientTestDrugSnapshotBackfillService::class)->backfill(false);
    }

    public function test_rejects_invalid_before_and_max_id_cli_options(): void
    {
        $this->seedConfiguredDrugs();

        $this->artisan('patient-tests:backfill-drug-snapshots', ['--max-id' => '0'])
            ->expectsOutputToContain('--max-id')
            ->assertFailed();

        $this->artisan('patient-tests:backfill-drug-snapshots', ['--max-id' => 'abc'])
            ->expectsOutputToContain('--max-id')
            ->assertFailed();

        $this->artisan('patient-tests:backfill-drug-snapshots', ['--before' => 'not-a-date'])
            ->expectsOutputToContain('Invalid --before')
            ->assertFailed();
    }
}
