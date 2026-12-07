<?php

namespace App\Libraries;

/**
 * Penyedia matriks jarak (meter) dan waktu tempuh (detik) antar titik.
 *
 * Provider dipilih lewat .env:
 *   DISTANCE_PROVIDER = osrm        (gratis, jarak jalan nyata, tanpa API key)
 *   DISTANCE_PROVIDER = haversine   (default, garis lurus x faktor jalan, tanpa internet)
 *
 * Opsional:
 *   OSRM_URL = https://router.project-osrm.org   (ganti jika pakai server OSRM sendiri)
 *
 * Hasil OSRM di-cache di tabel distance_cache.
 */
class DistanceService
{
    private const FAKTOR_JALAN  = 1.3;
    private const KECEPATAN_KMH = 30.0;
    private const BLOK_OSRM     = 40;        // 40 asal + 40 tujuan = 80 koordinat (batas demo server: 100)
    private const JEDA_OSRM_US  = 1100000;   // patuhi batas ~1 request/detik server publik
    private const JARAK_BUNTU   = 10000000;  // dipakai jika rute tidak ditemukan
    private const DURASI_BUNTU  = 86400;

    private string $provider;
    private string $osrmUrl;
    private $db;

    public function __construct()
    {
        $this->provider = strtolower((string) env('DISTANCE_PROVIDER', 'haversine'));
        $this->osrmUrl  = rtrim((string) env('OSRM_URL', 'https://router.project-osrm.org'), '/');
        $this->db       = \Config\Database::connect();

        if (!in_array($this->provider, ['osrm', 'haversine'], true)) {
            $this->provider = 'haversine';
        }
    }

    public function provider(): string
    {
        return $this->provider;
    }

    /**
     * @param array $titik daftar [ ['lat'=>float,'lng'=>float], ... ] (indeks 0 = outlet)
     * @return array ['jarak' => int[][], 'durasi' => int[][]]
     */
    public function matriks(array $titik): array
    {
        $n = count($titik);
        $jarak  = array_fill(0, $n, array_fill(0, $n, 0));
        $durasi = array_fill(0, $n, array_fill(0, $n, 0));

        if ($this->provider === 'osrm') {
            return $this->matriksOsrm($titik, $jarak, $durasi);
        }

        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($i === $j) {
                    continue;
                }
                [$m, $s] = $this->haversine($titik[$i], $titik[$j]);
                $jarak[$i][$j]  = $m;
                $durasi[$i][$j] = $s;
            }
        }
        return ['jarak' => $jarak, 'durasi' => $durasi];
    }

    private function haversine(array $a, array $b): array
    {
        $r = 6371000.0;
        $dLat = deg2rad($b['lat'] - $a['lat']);
        $dLng = deg2rad($b['lng'] - $a['lng']);
        $h = sin($dLat / 2) ** 2
            + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin($dLng / 2) ** 2;
        $lurus = 2 * $r * asin(min(1.0, sqrt($h)));
        $jalan = $lurus * self::FAKTOR_JALAN;
        $detik = $jalan / (self::KECEPATAN_KMH * 1000 / 3600);
        return [(int) round($jalan), (int) round($detik)];
    }

    private function kunci(array $a, array $b): string
    {
        return sprintf('%.6f,%.6f>%.6f,%.6f', $a['lat'], $a['lng'], $b['lat'], $b['lng']);
    }

    private function matriksOsrm(array $titik, array $jarak, array $durasi): array
    {
        $n = count($titik);

        // 1) ambil dari cache (satu query per 500 kunci, bukan satu per pasangan)
        $kunciPasangan = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($i !== $j) {
                    $kunciPasangan[$this->kunci($titik[$i], $titik[$j])] = [$i, $j];
                }
            }
        }
        foreach (array_chunk(array_keys($kunciPasangan), 500) as $potong) {
            $rows = $this->db->table('distance_cache')
                ->whereIn('pair_key', $potong)
                ->where('provider', 'osrm')
                ->get()->getResultArray();
            foreach ($rows as $row) {
                [$i, $j] = $kunciPasangan[$row['pair_key']];
                $jarak[$i][$j]  = (int) $row['jarak_m'];
                $durasi[$i][$j] = (int) $row['durasi_s'];
                unset($kunciPasangan[$row['pair_key']]);
            }
        }
        if (!$kunciPasangan) {
            return ['jarak' => $jarak, 'durasi' => $durasi];
        }

        // pasangan yang belum ada di cache
        $belum = array_values($kunciPasangan);

        // 2) minta ke OSRM per blok
        $blok   = self::BLOK_OSRM;
        $client = \Config\Services::curlrequest(['timeout' => 60, 'http_errors' => false]);
        $baru   = [];
        $pertama = true;

        for ($oi = 0; $oi < $n; $oi += $blok) {
            for ($di = 0; $di < $n; $di += $blok) {
                $oKeys = range($oi, min($oi + $blok, $n) - 1);
                $dKeys = range($di, min($di + $blok, $n) - 1);

                $perlu = false;
                foreach ($belum as [$i, $j]) {
                    if ($i >= $oi && $i < $oi + $blok && $j >= $di && $j < $di + $blok) {
                        $perlu = true;
                        break;
                    }
                }
                if (!$perlu) {
                    continue;
                }

                if (!$pertama) {
                    usleep(self::JEDA_OSRM_US);
                }
                $pertama = false;

                $semua = array_merge($oKeys, $dKeys);
                $koord = implode(';', array_map(
                    fn($k) => $titik[$k]['lng'] . ',' . $titik[$k]['lat'],
                    $semua
                ));
                $a = count($oKeys);

                $res = $client->get($this->osrmUrl . '/table/v1/driving/' . $koord, [
                    'query' => [
                        'annotations'  => 'distance,duration',
                        'sources'      => implode(';', range(0, $a - 1)),
                        'destinations' => implode(';', range($a, count($semua) - 1)),
                    ],
                    'headers' => ['User-Agent' => 'spin-cycle-skripsi/1.0'],
                ]);
                $json = json_decode((string) $res->getBody(), true);
                if (!is_array($json) || ($json['code'] ?? '') !== 'Ok') {
                    throw new \RuntimeException('OSRM: ' . ($json['message'] ?? $json['code'] ?? ('HTTP ' . $res->getStatusCode())));
                }

                foreach ($json['distances'] as $r => $baris) {
                    foreach ($baris as $c => $nilai) {
                        $i = $oKeys[$r];
                        $j = $dKeys[$c];
                        if ($i === $j) {
                            continue;
                        }
                        $dur = $json['durations'][$r][$c] ?? null;
                        $jarak[$i][$j]  = $nilai === null ? self::JARAK_BUNTU : (int) round($nilai);
                        $durasi[$i][$j] = $dur === null ? self::DURASI_BUNTU : (int) round($dur);

                        if ($nilai !== null && $dur !== null) {
                            $baru[] = [
                                'pair_key' => $this->kunci($titik[$i], $titik[$j]),
                                'provider' => 'osrm',
                                'jarak_m'  => $jarak[$i][$j],
                                'durasi_s' => $durasi[$i][$j],
                            ];
                        }
                    }
                }
            }
        }

        // 3) simpan ke cache
        foreach (array_chunk($baru, 500) as $potong) {
            $this->db->table('distance_cache')->ignore(true)->insertBatch($potong);
        }

        return ['jarak' => $jarak, 'durasi' => $durasi];
    }
}