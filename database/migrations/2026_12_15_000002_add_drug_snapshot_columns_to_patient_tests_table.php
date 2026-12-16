<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add immutable historical snapshot columns (DrugName, CutOff) to PatientTests.
     * Existing historical records remain NULL and are never backfilled from current configuration.
     */
    public function up(): void
    {
        if (!Schema::hasTable('PatientTests')) {
            return;
        }

        if (!Schema::hasColumn('PatientTests', 'DrugName')) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->string('DrugName', 150)->nullable();
            });
        }

        if (!Schema::hasColumn('PatientTests', 'CutOff')) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->integer('CutOff')->nullable();
            });
        }
    }

    /**
     * Reverse the migration.
     */
    public function down(): void
    {
        if (!Schema::hasTable('PatientTests')) {
            return;
        }

        if (Schema::hasColumn('PatientTests', 'CutOff')) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->dropColumn('CutOff');
            });
        }

        if (Schema::hasColumn('PatientTests', 'DrugName')) {
            Schema::table('PatientTests', function (Blueprint $table) {
                $table->dropColumn('DrugName');
            });
        }
    }
};
