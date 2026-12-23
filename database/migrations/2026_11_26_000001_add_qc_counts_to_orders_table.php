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
                if (!Schema::hasColumn('orders', 'qc_lulus')) {
                    $table->unsignedInteger('qc_lulus')->default(0)->after('jumlah');
                }
                if (!Schema::hasColumn('orders', 'qc_ditolak')) {
                    $table->unsignedInteger('qc_ditolak')->default(0)->after('qc_lulus');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'qc_lulus')) {
                    $table->dropColumn('qc_lulus');
                }
                if (Schema::hasColumn('orders', 'qc_ditolak')) {
                    $table->dropColumn('qc_ditolak');
                }
            });
        }
    }
};

