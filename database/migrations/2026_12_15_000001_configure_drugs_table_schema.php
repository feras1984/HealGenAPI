<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UNIQUE_CODE_INDEX = 'uq_drugs_code';

    /**
     * Ensure dbo.drugs exists with the required schema (nullable cut_off, unique code, zero seeded records).
     */
    public function up(): void
    {
        if (!Schema::hasTable('drugs')) {
            Schema::create('drugs', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('code', 50)->unique(self::UNIQUE_CODE_INDEX);
                $table->integer('cut_off')->nullable();
                $table->timestamps();
            });

            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlsrv') {
            DB::statement('ALTER TABLE [dbo].[drugs] ALTER COLUMN [cut_off] INT NULL;');

            if (!$this->codeUniqueConstraintExists($driver)) {
                DB::statement(
                    'ALTER TABLE [dbo].[drugs] ADD CONSTRAINT [' . self::UNIQUE_CODE_INDEX . '] UNIQUE ([code]);'
                );
            }

            return;
        }

        Schema::table('drugs', function (Blueprint $table) {
            $table->integer('cut_off')->nullable()->change();
        });

        if (!$this->codeUniqueConstraintExists($driver)) {
            Schema::table('drugs', function (Blueprint $table) {
                $table->unique('code', self::UNIQUE_CODE_INDEX);
            });
        }
    }

    /**
     * Reverse the migration safely without destroying existing Centre-configured rows.
     */
    public function down(): void
    {
        if (!Schema::hasTable('drugs')) {
            return;
        }

        $hasNullCutOffs = DB::table('drugs')->whereNull('cut_off')->exists();
        if ($hasNullCutOffs) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlsrv') {
            DB::statement('ALTER TABLE [dbo].[drugs] ALTER COLUMN [cut_off] INT NOT NULL;');

            return;
        }

        Schema::table('drugs', function (Blueprint $table) {
            $table->unsignedInteger('cut_off')->nullable(false)->change();
        });
    }

    private function codeUniqueConstraintExists(string $driver): bool
    {
        if ($driver === 'sqlsrv') {
            return DB::selectOne(
                "SELECT 1 AS found
                 FROM sys.indexes i
                 INNER JOIN sys.index_columns ic
                     ON i.object_id = ic.object_id AND i.index_id = ic.index_id
                 INNER JOIN sys.columns c
                     ON ic.object_id = c.object_id AND ic.column_id = c.column_id
                 WHERE i.object_id = OBJECT_ID(N'dbo.drugs')
                   AND i.is_unique = 1
                   AND c.name = N'code'"
            ) !== null;
        }

        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('drugs')");
            foreach ($indexes as $index) {
                if ((int) ($index->unique ?? 0) !== 1) {
                    continue;
                }
                $indexName = str_replace("'", "''", (string) ($index->name ?? ''));
                $columns = DB::select("PRAGMA index_info('{$indexName}')");
                if (count($columns) === 1 && ($columns[0]->name ?? null) === 'code') {
                    return true;
                }
            }

            return false;
        }

        return false;
    }
};
