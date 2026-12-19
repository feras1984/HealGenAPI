<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FK_NAME = 'FK_PatientTests_Drugs';
    private const INDEX_NAME = 'idx_pt_drug_id';

    /**
     * Safely remove DrugId and all dependent foreign keys, indexes, and default constraints from PatientTests.
     */
    public function up(): void
    {
        if (!Schema::hasTable('PatientTests') || !Schema::hasColumn('PatientTests', 'DrugId')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlsrv') {
            $this->dropSqlServerDrugIdDependencies();

            DB::statement('ALTER TABLE [PatientTests] DROP COLUMN [DrugId];');

            return;
        }

        if ($driver === 'sqlite') {
            $this->dropSqliteDrugIdDependencies();

            Schema::table('PatientTests', function (Blueprint $table) {
                $table->dropColumn('DrugId');
            });

            return;
        }

        Schema::table('PatientTests', function (Blueprint $table) {
            try {
                $table->dropForeign(self::FK_NAME);
            } catch (\Throwable) {
                // Ignore if FK does not exist
            }

            try {
                $table->dropIndex(self::INDEX_NAME);
            } catch (\Throwable) {
                // Ignore if index does not exist
            }

            $table->dropColumn('DrugId');
        });
    }

    /**
     * Reverse the migration by restoring nullable DrugId, index, and foreign key (without ON DELETE RESTRICT).
     */
    public function down(): void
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

        if (!$this->indexExists($driver, self::INDEX_NAME)) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->index('DrugId', self::INDEX_NAME);
            });
        }

        if (Schema::hasTable('drugs') && !$this->foreignKeyExists($driver, self::FK_NAME)) {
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
    }

    private function dropSqlServerDrugIdDependencies(): void
    {
        $foreignKeys = DB::select(
            "SELECT DISTINCT fk.name AS constraint_name
             FROM sys.foreign_keys fk
             INNER JOIN sys.foreign_key_columns fkc
                 ON fk.object_id = fkc.constraint_object_id
             INNER JOIN sys.columns c
                 ON fkc.parent_object_id = c.object_id AND fkc.parent_column_id = c.column_id
             WHERE fk.parent_object_id = OBJECT_ID(N'PatientTests')
               AND c.name = N'DrugId'"
        );

        foreach ($foreignKeys as $fk) {
            $name = str_replace(']', ']]', (string) $fk->constraint_name);
            DB::statement("ALTER TABLE [PatientTests] DROP CONSTRAINT [{$name}];");
        }

        $indexes = DB::select(
            "SELECT DISTINCT i.name AS index_name, i.is_unique_constraint
             FROM sys.indexes i
             INNER JOIN sys.index_columns ic
                 ON i.object_id = ic.object_id AND i.index_id = ic.index_id
             INNER JOIN sys.columns c
                 ON ic.object_id = c.object_id AND ic.column_id = c.column_id
             WHERE i.object_id = OBJECT_ID(N'PatientTests')
               AND i.is_primary_key = 0
               AND i.name IS NOT NULL
               AND c.name = N'DrugId'"
        );

        foreach ($indexes as $idx) {
            $name = str_replace(']', ']]', (string) $idx->index_name);
            if (!empty($idx->is_unique_constraint)) {
                DB::statement("ALTER TABLE [PatientTests] DROP CONSTRAINT [{$name}];");
            } else {
                DB::statement("DROP INDEX [{$name}] ON [PatientTests];");
            }
        }

        $defaultConstraints = DB::select(
            "SELECT DISTINCT dc.name AS constraint_name
             FROM sys.default_constraints dc
             INNER JOIN sys.columns c
                 ON dc.parent_object_id = c.object_id AND dc.parent_column_id = c.column_id
             WHERE dc.parent_object_id = OBJECT_ID(N'PatientTests')
               AND c.name = N'DrugId'"
        );

        foreach ($defaultConstraints as $dc) {
            $name = str_replace(']', ']]', (string) $dc->constraint_name);
            DB::statement("ALTER TABLE [PatientTests] DROP CONSTRAINT [{$name}];");
        }
    }

    private function dropSqliteDrugIdDependencies(): void
    {
        $foreignKeys = DB::select("PRAGMA foreign_key_list('PatientTests')");
        $hasDrugIdFk = false;
        foreach ($foreignKeys as $fk) {
            if (($fk->from ?? null) === 'DrugId') {
                $hasDrugIdFk = true;
                break;
            }
        }

        if ($hasDrugIdFk) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->dropForeign(['DrugId']);
            });
        }

        $indexes = DB::select("PRAGMA index_list('PatientTests')");
        foreach ($indexes as $index) {
            $indexName = (string) ($index->name ?? '');
            if ($indexName === '' || str_starts_with($indexName, 'sqlite_autoindex_')) {
                continue;
            }

            $escaped = str_replace("'", "''", $indexName);
            $cols = DB::select("PRAGMA index_info('{$escaped}')");
            foreach ($cols as $col) {
                if (($col->name ?? null) === 'DrugId') {
                    Schema::table('PatientTests', function (Blueprint $table) use ($indexName) {
                        $table->dropIndex($indexName);
                    });
                    break;
                }
            }
        }
    }

    private function foreignKeyExists(string $driver, string $name): bool
    {
        if ($driver === 'sqlsrv') {
            return DB::selectOne(
                "SELECT 1 AS found
                 FROM sys.foreign_keys
                 WHERE parent_object_id = OBJECT_ID(N'PatientTests')
                   AND name = ?",
                [$name]
            ) !== null;
        }

        if ($driver === 'sqlite') {
            $fks = DB::select("PRAGMA foreign_key_list('PatientTests')");
            foreach ($fks as $fk) {
                if (($fk->from ?? null) === 'DrugId') {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    private function indexExists(string $driver, string $name): bool
    {
        if ($driver === 'sqlsrv') {
            return DB::selectOne(
                "SELECT 1 AS found
                 FROM sys.indexes
                 WHERE object_id = OBJECT_ID(N'PatientTests')
                   AND name = ?",
                [$name]
            ) !== null;
        }

        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('PatientTests')");
            foreach ($indexes as $index) {
                if (($index->name ?? null) === $name) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }
};
