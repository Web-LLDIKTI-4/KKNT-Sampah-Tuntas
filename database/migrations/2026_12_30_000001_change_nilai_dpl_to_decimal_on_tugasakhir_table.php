<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Nilai 0-100 dengan maks 2 desimal
    public function up(): void
    {
        Schema::table('tugasakhir', function (Blueprint $table) {
            $table->decimal('nilai_dpl', 5, 2)->nullable()->change();
        });
    }

    // Rollback membulatkan nilai desimal
    public function down(): void
    {
        Schema::table('tugasakhir', function (Blueprint $table) {
            $table->integer('nilai_dpl')->nullable()->change();
        });
    }
};
