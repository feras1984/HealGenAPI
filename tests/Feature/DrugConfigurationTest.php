<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Drug;
use App\Models\Language;
use App\Models\PatientHeader;
use App\Models\PatientTest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DrugConfigurationTest extends TestCase
{
    private User $adminUser;
    private User $expertUser;
    private User $inspectorUser;
    private User $employeeUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge();

        $this->createSchema();
        $this->seedUsers();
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
            $table->string('Status')->default('Imported');
            $table->string('IngestionSource', 20)->default('excel');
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

        Schema::create('location_inspectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id');
            $table->foreignId('user_id');
            $table->boolean('is_active')->default(true);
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

    private function seedUsers(): void
    {
        Language::create(['name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'is_active' => true]);
        Language::create(['name' => 'Arabic', 'code' => 'ar', 'direction' => 'rtl', 'is_active' => true]);

        $this->adminUser = $this->makeUser('admin@healgen.test', 'Super', 'Admin', 'Administrator');
        $this->expertUser = $this->makeUser('expert@healgen.test', 'Lead', 'Expert', 'Expert');
        $this->inspectorUser = $this->makeUser('inspector@healgen.test', 'Lab', 'Inspector', 'Inspector');
        $this->employeeUser = $this->makeUser('employee@healgen.test', 'Device', 'Operator', 'Employee');
    }

    private function makeUser(string $email, string $first, string $last, string $role): User
    {
        $ref = Admin::create(['first_name' => $first, 'last_name' => $last, 'role' => $role]);

        return User::create([
            'email' => $email,
            'reference_id' => $ref->id,
            'reference_type' => Admin::class,
        ]);
    }

    public function test_admin_can_crud_drugs_with_numeric_zero_and_null_cut_offs(): void
    {
        // Initially empty
        $this->actingAs($this->adminUser)
            ->getJson('/drug-configuration/data')
            ->assertOk()
            ->assertJson([
                'status' => true,
                'data' => [],
            ]);

        // Create with positive cut_off (and verify code normalization to uppercase)
        $createRes = $this->actingAs($this->adminUser)
            ->postJson('/drug-configuration', [
                'name' => '  Amphetamine  ',
                'code' => '  amp  ',
                'cut_off' => 1000,
            ]);

        $createRes->assertStatus(201)
            ->assertJson([
                'status' => true,
                'drug' => [
                    'name' => 'Amphetamine',
                    'code' => 'AMP',
                    'cutOff' => 1000,
                ],
            ]);

        $ampId = $createRes->json('drug.id');

        // Create with NULL cut_off (empty string)
        $nullRes = $this->actingAs($this->adminUser)
            ->postJson('/drug-configuration', [
                'name' => 'Fentanyl',
                'code' => 'FEN',
                'cut_off' => '',
            ]);

        $nullRes->assertStatus(201)
            ->assertJson([
                'status' => true,
                'drug' => [
                    'name' => 'Fentanyl',
                    'code' => 'FEN',
                    'cutOff' => null,
                ],
            ]);

        // Create with zero cut_off (valid non-negative integer)
        $zeroRes = $this->actingAs($this->adminUser)
            ->postJson('/drug-configuration', [
                'name' => 'Zero Threshold Substance',
                'code' => 'ZRO',
                'cut_off' => 0,
            ]);

        $zeroRes->assertStatus(201)
            ->assertJson([
                'status' => true,
                'drug' => [
                    'code' => 'ZRO',
                    'cutOff' => 0,
                ],
            ]);

        // Update existing drug keeping same code
        $updateRes = $this->actingAs($this->adminUser)
            ->patchJson("/drug-configuration/{$ampId}", [
                'name' => 'Amphetamine Updated',
                'code' => 'AMP',
                'cut_off' => 500,
            ]);

        $updateRes->assertOk()
            ->assertJson([
                'status' => true,
                'drug' => [
                    'id' => $ampId,
                    'name' => 'Amphetamine Updated',
                    'code' => 'AMP',
                    'cutOff' => 500,
                ],
            ]);

        // Delete drug
        $this->actingAs($this->adminUser)
            ->deleteJson("/drug-configuration/{$ampId}")
            ->assertOk()
            ->assertJson(['status' => true]);

        $this->assertDatabaseMissing('drugs', ['id' => $ampId]);
        $this->assertDatabaseHas('system_audit_logs', ['action' => 'DRUG_CREATED', 'entity_type' => 'Drug']);
        $this->assertDatabaseHas('system_audit_logs', ['action' => 'DRUG_UPDATED', 'entity_type' => 'Drug']);
        $this->assertDatabaseHas('system_audit_logs', ['action' => 'DRUG_DELETED', 'entity_type' => 'Drug']);
    }

    public function test_validation_rejects_duplicate_codes_missing_fields_and_invalid_cut_off(): void
    {
        Drug::create(['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000]);
        $thc = Drug::create(['name' => 'Cannabinoid', 'code' => 'THC', 'cut_off' => 50]);

        // Missing required fields
        $this->actingAs($this->adminUser)
            ->postJson('/drug-configuration', [
                'name' => '',
                'code' => '',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'code']);

        // Duplicate code (case-insensitive & trimmed)
        $this->actingAs($this->adminUser)
            ->postJson('/drug-configuration', [
                'name' => 'Duplicate Amphetamine',
                'code' => '  amp ',
                'cut_off' => 500,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);

        // Updating THC to collide with AMP must fail
        $this->actingAs($this->adminUser)
            ->patchJson("/drug-configuration/{$thc->id}", [
                'name' => 'Cannabinoid',
                'code' => 'amp',
                'cut_off' => 50,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);

        // Negative cut_off rejected
        $this->actingAs($this->adminUser)
            ->postJson('/drug-configuration', [
                'name' => 'Cocaine',
                'code' => 'COC',
                'cut_off' => -1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cut_off']);

        // Decimal / non-integer cut_off rejected
        $this->actingAs($this->adminUser)
            ->postJson('/drug-configuration', [
                'name' => 'Cocaine',
                'code' => 'COC',
                'cut_off' => '300.5',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cut_off']);
    }

    public function test_only_administrator_can_access_or_mutate_drug_configuration(): void
    {
        $drug = Drug::create(['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000]);

        // Unauthenticated requests
        $this->get('/en/drug-configuration')->assertRedirect('/en/login');
        $this->getJson('/drug-configuration/data')->assertStatus(401);
        $this->postJson('/drug-configuration', ['name' => 'Test', 'code' => 'TST', 'cut_off' => 100])->assertStatus(401);

        // Non-Admin roles (Expert, Inspector, Employee) must all receive 403 Forbidden
        foreach ([$this->expertUser, $this->inspectorUser, $this->employeeUser] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get('/en/drug-configuration')->assertStatus(403);
            $this->actingAs($nonAdmin)->getJson('/drug-configuration/data')->assertStatus(403);
            $this->actingAs($nonAdmin)->postJson('/drug-configuration', [
                'name' => 'Cocaine',
                'code' => 'COC',
                'cut_off' => 300,
            ])->assertStatus(403);
            $this->actingAs($nonAdmin)->patchJson("/drug-configuration/{$drug->id}", [
                'name' => 'Tampered',
                'code' => 'AMP',
                'cut_off' => 10,
            ])->assertStatus(403);
            $this->actingAs($nonAdmin)->deleteJson("/drug-configuration/{$drug->id}")->assertStatus(403);
            $this->actingAs($nonAdmin)->postJson('/drug-configuration/validate/code', ['code' => 'COC'])->assertStatus(403);
        }

        // Verify original drug remains unmodified
        $drug->refresh();
        $this->assertSame('Amphetamine', $drug->name);
        $this->assertSame(1000, $drug->cut_off);

        // Admin can access Inertia page
        $this->actingAs($this->adminUser)
            ->get('/en/drug-configuration')
            ->assertOk();
    }

    public function test_updating_or_deleting_drug_configuration_never_modifies_existing_patient_tests(): void
    {
        $drug = Drug::create(['name' => 'Amphetamine', 'code' => 'AMP', 'cut_off' => 1000]);

        $header = PatientHeader::create([
            'PatientId' => 'P-SNAP-01',
            'Status' => 'Confirmed',
            'IngestionSource' => 'excel',
        ]);

        $historicalTest = PatientTest::create([
            'PatientHeaderId' => $header->Id,
            'Substance' => 'AMP',
            'DrugName' => 'Amphetamine',
            'CutOff' => 1000,
            'SoftwareResult' => '(-)Negative',
            'VisualResult' => '(-)Negative',
        ]);

        // Update drug config
        $this->actingAs($this->adminUser)
            ->patchJson("/drug-configuration/{$drug->id}", [
                'name' => 'Amphetamine New',
                'code' => 'AMP',
                'cut_off' => 500,
            ])
            ->assertOk();

        $historicalTest->refresh();
        $this->assertSame('Amphetamine', $historicalTest->DrugName);
        $this->assertSame(1000, $historicalTest->CutOff);

        // Delete drug config
        $this->actingAs($this->adminUser)
            ->deleteJson("/drug-configuration/{$drug->id}")
            ->assertOk();

        $historicalTest->refresh();
        $this->assertSame('Amphetamine', $historicalTest->DrugName);
        $this->assertSame(1000, $historicalTest->CutOff);
    }
}
