<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('materials')) {
            Schema::create('materials', function (Blueprint $table) {
                $table->id();
                $table->string('nama');
                $table->string('satuan')->default('meter');
                $table->decimal('stok', 10, 2)->default(0);
                $table->decimal('stok_minimum', 10, 2)->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('apparels')) {
            Schema::create('apparels', function (Blueprint $table) {
                $table->id();
                $table->string('kode')->unique();
                $table->string('nama');
                $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
                $table->string('bahan')->nullable();
                $table->decimal('kebutuhan_per_pcs', 8, 2)->default(0);
                $table->string('satuan')->default('meter');
                $table->timestamps();
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'apparel_id')) {
                    $table->foreignId('apparel_id')->nullable()->after('kode_seri')->constrained('apparels')->nullOnDelete();
                }
                if (!Schema::hasColumn('orders', 'kebutuhan_kain')) {
                    $table->decimal('kebutuhan_kain', 10, 2)->nullable()->after('jumlah');
                }
                if (!Schema::hasColumn('orders', 'stok_dikurangi')) {
                    $table->boolean('stok_dikurangi')->default(false)->after('kebutuhan_kain');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'apparel_id')) {
                    $table->dropConstrainedForeignId('apparel_id');
                }
                if (Schema::hasColumn('orders', 'kebutuhan_kain')) {
                    $table->dropColumn('kebutuhan_kain');
                }
                if (Schema::hasColumn('orders', 'stok_dikurangi')) {
                    $table->dropColumn('stok_dikurangi');
                }
            });
        }

        Schema::dropIfExists('apparels');
        Schema::dropIfExists('materials');
    }
};

