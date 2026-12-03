<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hargasIndexes = collect(DB::select('SHOW INDEX FROM hargas'))->pluck('Key_name')->all();

        Schema::table('hargas', function (Blueprint $table) use ($hargasIndexes) {
            if (!in_array('idx_hargas_id_komoditas', $hargasIndexes, true)) {
                $table->index('id_komoditas', 'idx_hargas_id_komoditas');
            }
            if (!in_array('idx_hargas_id_komoditas_harian', $hargasIndexes, true)) {
                $table->index('id_komoditas_harian', 'idx_hargas_id_komoditas_harian');
            }
        });

        $komoditasIndexes = collect(DB::select('SHOW INDEX FROM komoditas'))->pluck('Key_name')->all();

        Schema::table('komoditas', function (Blueprint $table) use ($komoditasIndexes) {
            if (!in_array('idx_komoditas_id_komoditas', $komoditasIndexes, true)) {
                $table->index('id_komoditas', 'idx_komoditas_id_komoditas');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hargas', function (Blueprint $table) {
            $table->dropIndex('idx_hargas_id_komoditas');
            $table->dropIndex('idx_hargas_id_komoditas_harian');
        });

        Schema::table('komoditas', function (Blueprint $table) {
            $table->dropIndex('idx_komoditas_id_komoditas');
        });
    }
};
