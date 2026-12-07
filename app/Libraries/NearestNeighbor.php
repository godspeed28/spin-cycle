<?php

namespace App\Libraries;

/**
 * Pembanding: heuristik Nearest Neighbor (selalu ke titik terdekat berikutnya)
 * dan rute urutan pesanan (tanpa optimasi).
 */
class NearestNeighbor
{
    public function jalankan(array $biaya): array
    {
        $mulai = microtime(true);
        $n = count($biaya) - 1;
        $sisa = $n > 0 ? range(1, $n) : [];
        $rute = [];
        $sekarang = 0;

        while ($sisa) {
            $pilih = null;
            $min = PHP_INT_MAX;
            foreach ($sisa as $k => $j) {
                if ($biaya[$sekarang][$j] < $min) {
                    $min = $biaya[$sekarang][$j];
                    $pilih = $k;
                }
            }
            $sekarang = $sisa[$pilih];
            $rute[] = $sekarang;
            unset($sisa[$pilih]);
        }

        return [
            'rute'  => $rute,
            'biaya' => (new GeneticRoute())->total($rute, $biaya),
            'ms'    => (microtime(true) - $mulai) * 1000,
        ];
    }

    /** Rute sesuai urutan titik (urutan pesanan masuk) */
    public function urutan(array $biaya): array
    {
        $mulai = microtime(true);
        $n = count($biaya) - 1;
        $rute = $n > 0 ? range(1, $n) : [];
        return [
            'rute'  => $rute,
            'biaya' => (new GeneticRoute())->total($rute, $biaya),
            'ms'    => (microtime(true) - $mulai) * 1000,
        ];
    }
}
