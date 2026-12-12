<?php

use App\Services\PatientService\PatientTestDrugBackfillService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FK_NAME = 'FK_PatientTests_Drugs';
    private const INDEX_NAME = 'idx_pt_drug_id';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('PatientTests')) {
            return;
        }

        $driver = DB::getDriverName();

        if (!Schema::hasColumn('PatientTests', 'DrugId')) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->unsignedBigInteger('DrugId')->nullable();
            });
        }

        if (!$this->indexExists($driver)) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->index('DrugId', self::INDEX_NAME);
            });
        }

        if (Schema::hasTable('drugs') && !$this->foreignKeyExists($driver)) {
            if ($driver === 'sqlsrv') {
                DB::statement(
                    'ALTER TABLE [PatientTests] ADD CONSTRAINT [' . self::FK_NAME . '] '
                    . 'FOREIGN KEY ([DrugId]) REFERENCES [drugs]([id]) ON DELETE SET NULL ON UPDATE NO ACTION;'
                );
            } else {
                Schema::table('PatientTests', function (Blueprint $table) {
                    $table->foreign('DrugId', self::FK_NAME)
                        ->references('id')
                        ->on('drugs')
                        ->nullOnDelete();
                });
            }
        }

        if (Schema::hasTable('drugs')) {
            app(PatientTestDrugBackfillService::class)->backfill(false);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('PatientTests')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlsrv') {
            if ($this->foreignKeyExists($driver)) {
                DB::statement('ALTER TABLE [PatientTests] DROP CONSTRAINT [' . self::FK_NAME . '];');
            }

            if ($this->indexExists($driver)) {
                DB::statement('DROP INDEX [' . self::INDEX_NAME . '] ON [PatientTests];');
            }

            if (Schema::hasColumn('PatientTests', 'DrugId')) {
                Schema::table('PatientTests', function (Blueprint $table) {
                    $table->dropColumn('DrugId');
                });
            }

            return;
        }

        if ($driver === 'sqlite') {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->dropForeign(['DrugId']);
            });
        }

        if ($this->indexExists($driver)) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->dropIndex(self::INDEX_NAME);
            });
        }

        if (Schema::hasColumn('PatientTests', 'DrugId')) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->dropColumn('DrugId');
            });
        }
    }

    private function foreignKeyExists(string $driver): bool
    {
        if ($driver === 'sqlsrv') {
            return DB::selectOne(
                "SELECT 1 AS found
                 FROM sys.foreign_keys
                 WHERE parent_object_id = OBJECT_ID(N'PatientTests')
                   AND name = ?",
                [self::FK_NAME]
            ) !== null;
        }

        return false;
    }

    private function indexExists(string $driver): bool
    {
        if ($driver === 'sqlsrv') {
            return DB::selectOne(
                "SELECT 1 AS found
                 FROM sys.indexes
                 WHERE object_id = OBJECT_ID(N'PatientTests')
                   AND name = ?",
                [self::INDEX_NAME]
            ) !== null;
        }

        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('PatientTests')");
            foreach ($indexes as $index) {
                if (($index->name ?? null) === self::INDEX_NAME) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }
};
