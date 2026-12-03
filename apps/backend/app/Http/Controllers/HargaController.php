<?php

namespace App\Http\Controllers;

use App\Models\Harga;

class HargaController extends Controller
{
    public function index()
    {
        $hargas = Harga::select([
            'id_komoditas',
            'tanggal',
            'tahun',
            'bulan',
            'tanggal_angka',
            'harga',
            'kecamatan',
        ])
            ->orderByRaw('CAST(tahun AS UNSIGNED) DESC, CAST(bulan AS UNSIGNED) DESC, CAST(tanggal_angka AS UNSIGNED) DESC')
            ->limit(200)
            ->get();

        return response()->json($hargas);
    }
}
