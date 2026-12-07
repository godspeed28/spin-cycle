<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Outlet + 60 pesanan SIMULASI di sekitar Kota Semarang.
 * Semua pesanan simulasi memakai no_resi berawalan "SIM" agar mudah dibedakan
 * dari data asli, dan wajib disebut sebagai DATA SIMULASI di naskah jurnal.
 *
 * Jalankan: php spark db:seed RouteSeeder
 */
class RouteSeeder extends Seeder
{
    public function run()
    {
        // Outlet (titik awal & akhir rute). Ubah lewat database bila lokasi aslinya berbeda.
        if ($this->db->table('outlet')->countAllResults() === 0) {
            $this->db->table('outlet')->insert([
                'nama'      => 'Outlet SpinCycle (simulasi)',
                'alamat'    => 'Kawasan Simpang Lima, Semarang',
                'latitude'  => -6.9932000,
                'longitude' => 110.4203000,
            ]);
        }

        // Pusat-pusat kecamatan di Semarang (perkiraan koordinat)
        $pusat = [
            ['Semarang Tengah', -6.9903, 110.4230],
            ['Semarang Utara',  -6.9570, 110.4130],
            ['Semarang Timur',  -6.9780, 110.4400],
            ['Semarang Selatan', -7.0040, 110.4200],
            ['Candisari',       -7.0090, 110.4350],
            ['Gajahmungkur',    -7.0160, 110.4100],
            ['Gayamsari',       -7.0000, 110.4500],
            ['Pedurungan',      -7.0110, 110.4800],
            ['Tembalang',       -7.0513, 110.4408],
            ['Banyumanik',      -7.0600, 110.4140],
            ['Ngaliyan',        -6.9930, 110.3490],
            ['Genuk',           -6.9470, 110.4800],
        ];

        mt_srand(2026); // reproducible
        $rows = [];
        $hariIni = date('Y-m-d');

        for ($i = 1; $i <= 60; $i++) {
            $p = $pusat[($i - 1) % count($pusat)];
            // sebaran +/- 0.008 derajat (kurang lebih 900 m)
            $lat = $p[1] + (mt_rand(-800, 800) / 100000);
            $lng = $p[2] + (mt_rand(-800, 800) / 100000);
            $rows[] = [
                'no_resi'           => sprintf('SIM%03d', $i),
                'user_id'           => null,
                'nama'              => 'Pelanggan Simulasi ' . $i,
                'alamat'            => 'Titik simulasi ' . $i . ', ' . $p[0] . ', Semarang',
                'latitude'          => round($lat, 7),
                'longitude'         => round($lng, 7),
                'tanggal'           => $hariIni,
                'waktu'             => sprintf('%02d:%02d:00', mt_rand(8, 16), [0, 30][mt_rand(0, 1)]),
                'jenis_layanan'     => 'Wash & Fold',
                'jasa_express'      => 0,
                'total_berat'       => mt_rand(20, 80) / 10,
                'total_harga'       => mt_rand(20, 80) * 1000,
                'metode_pembayaran' => 'COD',
                'paid'              => 0,
                'status'            => 'Menunggu penjemputan',
            ];
        }

        // hindari duplikat bila seeder dijalankan ulang
        $this->db->table('orders')->like('no_resi', 'SIM', 'after')->delete();
        $this->db->table('orders')->insertBatch($rows);
    }
}
