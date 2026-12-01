<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'konveksi_jahit')) {
                    $table->string('konveksi_jahit')->default('belum_dimulai')->after('qc_ditolak');
                }
                if (!Schema::hasColumn('orders', 'konveksi_obras')) {
                    $table->string('konveksi_obras')->default('belum_dimulai')->after('konveksi_jahit');
                }
                if (!Schema::hasColumn('orders', 'konveksi_packing')) {
                    $table->string('konveksi_packing')->default('belum_dimulai')->after('konveksi_obras');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                foreach (['konveksi_jahit', 'konveksi_obras', 'konveksi_packing'] as $col) {
                    if (Schema::hasColumn('orders', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};

