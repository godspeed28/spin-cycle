<?php

namespace App\Libraries;

/**
 * Algoritma Genetika untuk optimasi rute (setara TSP: satu kurir, satu kendaraan,
 * berangkat dari outlet, mengunjungi semua titik tepat satu kali, kembali ke outlet).
 *
 *  - Kromosom   : permutasi indeks titik pelanggan (1..n-1); indeks 0 = outlet
 *  - Fitness    : 1 / total jarak (semakin kecil jarak, semakin baik)
 *  - Seleksi    : tournament
 *  - Crossover  : Order Crossover (OX)
 *  - Mutasi     : inversion (membalik sub-rute) atau swap (tukar dua titik)
 *  - Elitisme   : individu terbaik dibawa ke generasi berikutnya
 */
class GeneticRoute
{
    public function __construct(
        private int $populasi = 100,
        private int $generasi = 200,
        private float $pCrossover = 0.8,
        private float $pMutasi = 0.1,
        private int $ukuranTurnamen = 3,
        private int $elit = 2,
        private string $jenisMutasi = 'inversion', // 'inversion' atau 'swap'
    ) {
    }

    /**
     * @param int[][] $biaya matriks biaya (jarak dalam meter), indeks 0 = outlet
     * @return array ['rute'=>int[], 'biaya'=>int, 'riwayat'=>int[], 'ms'=>float]
     */
    public function jalankan(array $biaya, ?int $seed = null): array
    {
        $mulai = microtime(true);
        if ($seed !== null) {
            mt_srand($seed);
        }

        $n = count($biaya) - 1; // jumlah pelanggan
        if ($n <= 2) {
            $rute = $n > 0 ? range(1, $n) : [];
            return ['rute' => $rute, 'biaya' => $this->total($rute, $biaya), 'riwayat' => [],
                'ms' => (microtime(true) - $mulai) * 1000];
        }

        // populasi awal acak
        $pop = [];
        for ($i = 0; $i < $this->populasi; $i++) {
            $k = range(1, $n);
            shuffle($k);
            $pop[] = $k;
        }

        $terbaik = null;
        $biayaTerbaik = PHP_INT_MAX;
        $riwayat = [];

        for ($g = 0; $g < $this->generasi; $g++) {
            // evaluasi
            $nilai = [];
            foreach ($pop as $idx => $k) {
                $nilai[$idx] = $this->total($k, $biaya);
            }
            asort($nilai);
            $urut = array_keys($nilai);

            if ($nilai[$urut[0]] < $biayaTerbaik) {
                $biayaTerbaik = $nilai[$urut[0]];
                $terbaik = $pop[$urut[0]];
            }
            $riwayat[] = $biayaTerbaik;

            // generasi baru: elitisme
            $baru = [];
            for ($e = 0; $e < $this->elit && $e < count($urut); $e++) {
                $baru[] = $pop[$urut[$e]];
            }

            while (count($baru) < $this->populasi) {
                $p1 = $this->turnamen($pop, $nilai);
                $p2 = $this->turnamen($pop, $nilai);

                if ($this->acak() < $this->pCrossover) {
                    [$c1, $c2] = [$this->orderCrossover($p1, $p2), $this->orderCrossover($p2, $p1)];
                } else {
                    [$c1, $c2] = [$p1, $p2];
                }

                if ($this->acak() < $this->pMutasi) {
                    $c1 = $this->mutasi($c1);
                }
                if ($this->acak() < $this->pMutasi) {
                    $c2 = $this->mutasi($c2);
                }
                $baru[] = $c1;
                if (count($baru) < $this->populasi) {
                    $baru[] = $c2;
                }
            }
            $pop = $baru;
        }

        return [
            'rute'    => $terbaik,
            'biaya'   => $biayaTerbaik,
            'riwayat' => $riwayat,
            'ms'      => (microtime(true) - $mulai) * 1000,
        ];
    }

    /** Total biaya rute: outlet -> k[0] -> ... -> k[n-1] -> outlet */
    public function total(array $k, array $biaya): int
    {
        if (!$k) {
            return 0;
        }
        $t = $biaya[0][$k[0]];
        $c = count($k);
        for ($i = 0; $i < $c - 1; $i++) {
            $t += $biaya[$k[$i]][$k[$i + 1]];
        }
        return $t + $biaya[$k[$c - 1]][0];
    }

    private function acak(): float
    {
        return mt_rand() / mt_getrandmax();
    }

    private function turnamen(array $pop, array $nilai): array
    {
        $best = null;
        for ($i = 0; $i < $this->ukuranTurnamen; $i++) {
            $r = mt_rand(0, count($pop) - 1);
            if ($best === null || $nilai[$r] < $nilai[$best]) {
                $best = $r;
            }
        }
        return $pop[$best];
    }

    /** Order Crossover (OX) */
    private function orderCrossover(array $a, array $b): array
    {
        $n = count($a);
        $x = mt_rand(0, $n - 1);
        $y = mt_rand(0, $n - 1);
        if ($x > $y) {
            [$x, $y] = [$y, $x];
        }

        $anak = array_fill(0, $n, null);
        $dipakai = [];
        for ($i = $x; $i <= $y; $i++) {
            $anak[$i] = $a[$i];
            $dipakai[$a[$i]] = true;
        }

        $pos = ($y + 1) % $n;
        for ($i = 0; $i < $n; $i++) {
            $gen = $b[($y + 1 + $i) % $n];
            if (!isset($dipakai[$gen])) {
                $anak[$pos] = $gen;
                $pos = ($pos + 1) % $n;
            }
        }
        return $anak;
    }

    private function mutasi(array $k): array
    {
        $n = count($k);
        $i = mt_rand(0, $n - 1);
        $j = mt_rand(0, $n - 1);
        if ($i > $j) {
            [$i, $j] = [$j, $i];
        }
        if ($this->jenisMutasi === 'swap') {
            [$k[$i], $k[$j]] = [$k[$j], $k[$i]];
            return $k;
        }
        // inversion: balik urutan pada segmen [i..j]
        $segmen = array_reverse(array_slice($k, $i, $j - $i + 1));
        array_splice($k, $i, $j - $i + 1, $segmen);
        return $k;
    }
}
