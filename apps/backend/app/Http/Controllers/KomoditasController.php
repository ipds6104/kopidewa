<?php

namespace App\Http\Controllers;

use App\Models\Harga;
use App\Models\Komoditas;
use App\Services\HargaService;
use App\Services\KomoditasService;
use App\Services\SP2KPService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class KomoditasController extends Controller {
    public const CACHE_KEY_INDEX = 'api.komoditas.index.payload.v1';

    public function show($idKomoditas) {
        $komoditas = Komoditas::where('id_komoditas', $idKomoditas)
            ->with(['hargas' => function ($query) {
                $query->select([
                    'id_komoditas',
                    'tanggal',
                    'tahun',
                    'bulan',
                    'tanggal_angka',
                    'harga',
                    'kecamatan',
                ])->orderByRaw('CAST(tahun AS UNSIGNED) ASC, CAST(bulan AS UNSIGNED) ASC, CAST(tanggal_angka AS UNSIGNED) ASC');
            }])
            ->first();

        if ($komoditas) {
            return response()->json($komoditas);
        }

        return response(status: 404);
    }

    public function index() {
        $payload = Cache::remember(self::CACHE_KEY_INDEX, 3600, function () {
            $komoditasRows = DB::table('komoditas')
                ->select(['id', 'id_komoditas', 'nama'])
                ->orderBy('id')
                ->get();

            if ($komoditasRows->isEmpty()) {
                return null;
            }

            $hargasGrouped = DB::table('hargas')
                ->select([
                    'id_komoditas',
                    'tanggal',
                    'tahun',
                    'bulan',
                    'tanggal_angka',
                    'harga',
                    'kecamatan',
                ])
                ->orderByRaw('CAST(tahun AS UNSIGNED) ASC, CAST(bulan AS UNSIGNED) ASC, CAST(tanggal_angka AS UNSIGNED) ASC')
                ->get()
                ->groupBy('id_komoditas');

            $result = [];
            foreach ($komoditasRows as $k) {
                $result[] = [
                    'id' => $k->id,
                    'id_komoditas' => $k->id_komoditas,
                    'nama' => $k->nama,
                    'hargas' => ($hargasGrouped->get((string) $k->id_komoditas) ?? collect())->values()->all(),
                ];
            }

            return json_encode($result, JSON_UNESCAPED_UNICODE);
        });

        if ($payload === null) {
            $this->updateKomoditas();
            Cache::forget(self::CACHE_KEY_INDEX);
            return $this->index();
        }

        return response($payload, 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=60',
        ]);
    }

    public function updateKomoditas() {
        try {
            $last_try = now()->toDateString();
            if (config('app.pull_from_gsheet')) {
                $komoditasService = new KomoditasService();
                $hargaService = new HargaService();
                $komoditasService->syncDataKomoditas();
                $hargaService->syncDataHargaGabungan();
            }
            if (config('app.pull_from_sp2kp')) {
                SP2KPService::updateLatestData();
            }
            Harga::where('harga', 0)->delete();
            Cache::forget(self::CACHE_KEY_INDEX);

            $latest = Harga::orderByRaw('CAST(tahun AS UNSIGNED) DESC, CAST(bulan AS UNSIGNED) DESC, CAST(tanggal_angka AS UNSIGNED) DESC')->first();
            $last_date = null;
            if ($latest) {
                try {
                    $last_date = Carbon::createFromFormat('j/n/Y', $latest->tanggal)->toDateString();
                } catch (Exception $e) {
                    $last_date = Carbon::parse($latest->tanggal)->toDateString();
                }
            }

            return response()->json([
                'message' => 'success',
                'last_date' => $last_date,
                'last_try' => $last_try,
            ])->header('Access-Control-Allow-Origin', '*');
        } catch (Exception $e) {
            return response()->json(['message' => $e->getMessage()], 500)
                ->header('Access-Control-Allow-Origin', '*');
        }
    }
}
