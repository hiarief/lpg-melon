<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Harga modal per tabung (HPP). Semua periode sampai Desember 2026 memakai 16.000.
        Schema::table('periods', function (Blueprint $table) {
            $table->unsignedInteger('cost_price')->default(16000)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('periods', function (Blueprint $table) {
            $table->dropColumn('cost_price');
        });
    }
};
