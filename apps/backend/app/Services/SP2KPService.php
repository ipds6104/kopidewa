<?php

namespace App\Services;

use App\Models\Harga;
use App\Models\Komoditas;
use App\Supports\Helpers;
use App\Supports\TanggalMerah;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SP2KPService {
    /**
     * Base URL for SP2KP API
     */
    static string $baseUrl = 'https://api-sp2kp.kemendag.go.id';

    /**
     * Fetch daily price data from SP2KP API
     *
     * @param string|null $startDate Format Y-m-d
     * @param string|null $endDate Format Y-m-d
     * @param int $tipeKomoditasId
     * @param int $pasarId
     * @param int $skip
     * @param int $take
     * @return array
     */
    public static function fetchDailyPriceData(
        ?string $startDate = null,
        ?string $endDate = null,
        int $tipeKomoditasId = 1,
        // Use config default if not provided, allowing override
        int $pasarId = -1, // Use -1 or null as sentinel to load from config
        int $skip = 0,
        int $take = 10000
    ): array {
        $pasarId = ($pasarId === -1) ? config('tpid.sp2kp.pasar_id') : $pasarId;

        $startDate = $startDate ?? Carbon::now()->subDays(3)->format('Y-m-d');
        $endDate = $endDate ?? Carbon::now()->format('Y-m-d');

        $url = self::$baseUrl . "/trx/harga-harian";

        $params = [
            'skip' => $skip,
            'take' => $take,
            'tanggal_start' => $startDate,
            'tanggal_end' => $endDate,
            'tipe_komoditas_id' => $tipeKomoditasId,
            'pasar_id' => $pasarId
        ];

        Log::info("SP2KP API Request", $params);

        try {
            $response = Http::timeout(30)->retry(2, 500)->get($url, $params);

            // dump($response, $response->successful(), $response->json());
            if ($response->successful()) {
                $data = $response->json();
                Log::info("SP2KP API Response Success", [
                    'data_count' => count($data['data'] ?? []),
                    'meta' => $data['meta'] ?? null
                ]);
                return $data;
            } else {
                Log::error("SP2KP API request failed", [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'params' => $params
                ]);
                return [];
            }
        } catch (\Exception $e) {
            Log::error("Exception when calling SP2KP API", [
                'message' => $e->getMessage(),
                'params' => $params
            ]);
            return [];
        }
    }

    /**
     * Process and save data to database
     *
     * @param array $data
     * @return int Number of records processed
     */
    public static function processAndSaveData(array $data): int {
        $count = 0;
        $komoditas = Komoditas::get();
        // dump($data);

        Log::info("Processing data batch", ['total_items' => count($data)]);

        $now = now();
        foreach ($data as $item) {
            try {
                // Parse date components
                $date = Carbon::parse($item['tanggal']);
                $year = $date->format('Y');
                $month = $date->format('m');
                $day = $date->format('d');
                // dump($item);
                $pekan = Helpers::calculateWeeks($date);
                $namaKomoditas = $item['produk']['nama'];
                $komoditasItem = $komoditas->filter(fn($i) => $i->nama == $namaKomoditas)->first();

                if (!$komoditasItem) {
                    Log::warning("Komoditas not found", ['nama_komoditas' => $namaKomoditas]);
                    continue;
                }

                $idKomoditas = str_pad($komoditasItem->id_komoditas * 1, 3, '0', STR_PAD_LEFT);
                $idKomoditasHarian = "$idKomoditas-" . $date->format("Y-n-d");

                $idKomoditasPekanan = "$idKomoditas-" . $date->format("Y-n") . "-" . $pekan;
                $idKomoditasBulanan = "$idKomoditas-" . $date->format("Y-n");

                // Get responden/pedagang from the first detail item
                // $responden = '';
                // if (!empty($item['harga_harian_detail'][0]['pedagang']['nama'])) {
                //     $responden = $item['harga_harian_detail'][0]['pedagang']['nama'];
                // }

                // // Get kecamatan if available
                $kecamatan = config('tpid.region.district');
                // if (isset($item['pasar']['kode_kecamatan'])) {
                //     $kecamatan = $item['pasar']['kode_kecamatan'];
                // }

                // Construct data for database
                $hargaData = [
                    'id_komoditas_harian' => $idKomoditasHarian,
                    'id_komoditas_pekanan' => $idKomoditasPekanan,
                    'id_komoditas_bulanan' => $idKomoditasBulanan,
                    'id_pekan' => $pekan,
                    'tanggal' => $date->format('j/n/Y'),
                    'id_komoditas' => $idKomoditas * 1,
                    'tahun' => $year,
                    'bulan' => $month,
                    'tanggal_angka' => $day,
                    'harga' => intval($item['harga']),
                    'responden' => null,
                    'kecamatan' => $kecamatan,
                    'updated_at' => $now
                ];

                // Insert or update in database
                Harga::updateOrCreate(
                    [
                        'id_komoditas_harian' => $idKomoditasHarian,
                    ],
                    $hargaData
                );

                Log::debug("Data saved", [
                    'id_komoditas_harian' => $idKomoditasHarian,
                    'tanggal' => $date->format('Y-m-d'),
                    'komoditas' => $namaKomoditas,
                    'harga' => $item['harga']
                ]);

                $count++;
            } catch (\Exception $e) {
                // dump("Error:", $e);
                Log::error("Error processing SP2KP data item", [
                    'message' => $e->getMessage(),
                    'item_id' => $item['id'] ?? 'unknown',
                    'tanggal' => $item['tanggal'] ?? 'unknown',
                    'trace' => $e->getTraceAsString()
                ]);
            }
        }

        Log::info("Data batch processed", ['successful_count' => $count]);

        return $count;
    }

    /**
     * Harvest all data from SP2KP API
     *
     * @param string|null $startDate Format Y-m-d
     * @param string|null $endDate Format Y-m-d
     * @param int $tipeKomoditasId
     * @param int $pasarId
     * @return array Result statistics
     */
    public static function harvestAllData(
        ?string $startDate = null,
        ?string $endDate = null,
        int $tipeKomoditasId = 1,
        int $pasarId = -1
    ): array {
        $pasarId = ($pasarId === -1) ? config('tpid.sp2kp.pasar_id') : $pasarId;

        $startDate = $startDate ?? Carbon::now()->subDays(3)->format('Y-m-d');
        $endDate = $endDate ?? Carbon::now()->format('Y-m-d');

        // Ensure dates are in Y-m-d format
        if ($startDate instanceof Carbon) {
            $startDate = $startDate->format('Y-m-d');
        }
        if ($endDate instanceof Carbon) {
            $endDate = $endDate->format('Y-m-d');
        }

        Log::info("Starting harvest", [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'tipe_komoditas_id' => $tipeKomoditasId,
            'pasar_id' => $pasarId
        ]);

        $skip = 0;
        $take = 10000;
        $totalProcessed = 0;
        $totalPages = 1;
        $currentPage = 1;

        do {
            $response = self::fetchDailyPriceData(
                $startDate,
                $endDate,
                $tipeKomoditasId,
                $pasarId,
                $skip,
                $take
            );

            if (empty($response) || !isset($response['data']) || empty($response['data'])) {
                Log::warning("No data returned from API", ['page' => $currentPage]);
                break;
            }

            $processedCount = self::processAndSaveData($response['data']);
            $totalProcessed += $processedCount;
            // dump($totalProcessed);

            // Update pagination info
            if (isset($response['meta'])) {
                $totalPages = $response['meta']['last_page'] ?? 1;
                $currentPage = $response['meta']['page'] ?? 1;
            }

            Log::info("Page processed", [
                'current_page' => $currentPage,
                'total_pages' => $totalPages,
                'processed_this_page' => $processedCount,
                'total_processed' => $totalProcessed
            ]);

            // Prepare next page
            $skip += $take;
            $currentPage++;
        } while ($currentPage <= $totalPages);

        $result = [
            'total_processed' => $totalProcessed,
            'total_pages' => $totalPages,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];

        Log::info("Harvest completed", $result);

        return $result;
    }

    public static function updateLatestData() {
        Log::info("Starting updateLatestData");

        $today = Carbon::now()->startOfDay();
        $lastHarga = Harga::orderByRaw("STR_TO_DATE(tanggal, '%e/%c/%Y') DESC")->first();

        if (!$lastHarga) {
            Log::warning("No existing data in Harga table; harvesting last 90 days");
            $lastDate = $today->copy()->subDays(90);
        } else {
            try {
                $lastDate = Carbon::createFromFormat('j/n/Y', $lastHarga->tanggal)->startOfDay();
                Log::info("Last date from database (j/n/Y format)", ['last_date' => $lastDate->format('Y-m-d')]);
            } catch (Exception $e) {
                $lastDate = Carbon::parse($lastHarga->tanggal)->startOfDay();
                Log::info("Last date from database (parsed format)", ['last_date' => $lastDate->format('Y-m-d')]);
            }
        }

        // Always re-fetch at least the last 3 days to catch late-verified SP2KP updates
        $cursor = $lastDate->copy()->subDays(3);
        if ($cursor->gt($today)) {
            $cursor = $today->copy()->subDays(3);
        }

        Log::info("Date comparison", [
            'last_date' => $lastDate->format('Y-m-d'),
            'cursor_start' => $cursor->format('Y-m-d'),
            'target_date' => $today->format('Y-m-d'),
        ]);

        // Harvest in 60-day chunks up to today
        while ($cursor->lte($today)) {
            $chunkEnd = $cursor->copy()->addDays(60);
            if ($chunkEnd->gt($today)) {
                $chunkEnd = $today->copy();
            }

            Log::info("Triggering harvest for date range", [
                'from' => $cursor->format('Y-m-d'),
                'to' => $chunkEnd->format('Y-m-d')
            ]);

            self::harvestAllData($cursor->format('Y-m-d'), $chunkEnd->format('Y-m-d'));

            if ($chunkEnd->gte($today)) {
                break;
            }
            $cursor = $chunkEnd->copy()->addDay();
        }
    }
}
