<?php

namespace App\Controllers;

use App\Libraries\DistanceService;
use App\Libraries\GeneticRoute;
use App\Libraries\NearestNeighbor;
use App\Models\OrderModel;
use App\Models\OutletModel;
use App\Models\RouteExperimentModel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class RouteController extends BaseController
{
    private const MAKS_TITIK = 100;

    private OrderModel $orderModel;
    private OutletModel $outletModel;

    public function __construct()
    {
        $this->orderModel  = new OrderModel();
        $this->outletModel = new OutletModel();
    }

    private function bukanAdmin(): bool
    {
        return !session()->get('logged_in_admin');
    }

    /** Halaman optimasi rute */
    public function index()
    {
        if ($this->bukanAdmin()) {
            return redirect()->back();
        }

        helper('my');

        $tanggal = $this->request->getGet('tanggal');
        $builder = $this->orderModel
            ->where('latitude IS NOT NULL', null, false)
            ->where('longitude IS NOT NULL', null, false)
            ->whereIn('status', ['Menunggu penjemputan', 'Siap diantar'])
            ->orderBy('id', 'ASC');
        if ($tanggal) {
            $builder->where('tanggal', $tanggal);
        }

        $svc = new DistanceService();

        return view('admin/route', [
            'title'    => 'Optimasi Rute',
            'orders'   => $builder->findAll(),
            'outlet'   => $this->outletModel->first(),
            'tanggal'  => $tanggal,
            'provider' => $svc->provider(),
            'jsKey'    => (string) env('GOOGLE_MAPS_JS_KEY', ''),
        ]);
    }

    /** Hitung rute untuk pesanan terpilih: urutan pesanan vs Nearest Neighbor vs Genetika (JSON) */
    public function hitung()
    {
        if ($this->bukanAdmin()) {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'Akses ditolak']);
        }

        $ids = array_map('intval', (array) $this->request->getPost('order_ids'));
        if (count($ids) < 2) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Pilih minimal 2 pesanan.']);
        }
        if (count($ids) > self::MAKS_TITIK) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Maksimal ' . self::MAKS_TITIK . ' titik.']);
        }

        $outlet = $this->outletModel->first();
        if (!$outlet) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Data outlet belum ada. Jalankan RouteSeeder.']);
        }

        $orders = $this->orderModel->whereIn('id', $ids)
            ->where('latitude IS NOT NULL', null, false)->orderBy('id', 'ASC')->findAll();
        if (count($orders) < 2) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Pesanan terpilih belum punya koordinat.']);
        }

        $titik = [['lat' => (float) $outlet['latitude'], 'lng' => (float) $outlet['longitude']]];
        foreach ($orders as $o) {
            $titik[] = ['lat' => (float) $o['latitude'], 'lng' => (float) $o['longitude']];
        }

        try {
            $svc = new DistanceService();
            $m = $svc->matriks($titik);
        } catch (\Throwable $e) {
            return $this->response->setStatusCode(502)->setJSON(['error' => $e->getMessage()]);
        }

        $ga = $this->bangunGA();
        $nn = new NearestNeighbor();

        $hasil = [
            'urutan' => $nn->urutan($m['jarak']),
            'nn'     => $nn->jalankan($m['jarak']),
            'ga'     => $ga->jalankan($m['jarak']),
        ];
        $label = ['urutan' => 'Urutan pesanan (tanpa optimasi)', 'nn' => 'Nearest Neighbor', 'ga' => 'Algoritma Genetika'];

        $dasar = max(1, $hasil['urutan']['biaya']);
        $out = [];
        foreach ($hasil as $kode => $h) {
            $out[] = [
                'kode'        => $kode,
                'metode'      => $label[$kode],
                'jarak_m'     => $h['biaya'],
                'durasi_s'    => $this->durasiRute($h['rute'], $m['durasi']),
                'ms'          => round($h['ms'], 2),
                'hemat_persen' => round(($dasar - $h['biaya']) / $dasar * 100, 2),
                'rute'        => array_map(fn($i) => [
                    'id'      => $orders[$i - 1]['id'],
                    'no_resi' => $orders[$i - 1]['no_resi'],
                    'nama'    => $orders[$i - 1]['nama'],
                    'lat'     => $titik[$i]['lat'],
                    'lng'     => $titik[$i]['lng'],
                ], $h['rute']),
            ];
        }

        return $this->response->setJSON([
            'provider' => $svc->provider(),
            'outlet'   => $titik[0] + ['nama' => $outlet['nama']],
            'hasil'    => $out,
            'riwayat'  => $hasil['ga']['riwayat'],
        ]);
    }

    /** Jalankan batch eksperimen untuk data naskah, simpan ke route_experiments (JSON) */
    public function eksperimen()
    {
        if ($this->bukanAdmin()) {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'Akses ditolak']);
        }
        @set_time_limit(0);

        $skenario = array_values(array_unique(array_filter(array_map('intval',
            explode(',', (string) $this->request->getPost('skenario'))))));
        $ulangan = max(1, min(50, (int) $this->request->getPost('ulangan')));
        if (!$skenario) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Isi skenario, contoh: 10,20,30,50']);
        }

        $outlet = $this->outletModel->first();
        $semua = $this->orderModel->where('latitude IS NOT NULL', null, false)->orderBy('id', 'ASC')->findAll();
        if (!$outlet || !$semua) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Outlet/pesanan berkoordinat belum ada. Jalankan RouteSeeder.']);
        }

        $params = $this->parameterGA();
        $svc = new DistanceService();
        $nn = new NearestNeighbor();
        $batch = date('YmdHis');
        $model = new RouteExperimentModel();
        $ringkasan = [];
        $dilewati = [];

        foreach ($skenario as $N) {
            if ($N < 3 || $N > count($semua) || $N > self::MAKS_TITIK) {
                $dilewati[] = $N;
                continue;
            }
            $pakai = array_slice($semua, 0, $N);
            $titik = [['lat' => (float) $outlet['latitude'], 'lng' => (float) $outlet['longitude']]];
            foreach ($pakai as $o) {
                $titik[] = ['lat' => (float) $o['latitude'], 'lng' => (float) $o['longitude']];
            }
            try {
                $m = $svc->matriks($titik);
            } catch (\Throwable $e) {
                return $this->response->setStatusCode(502)->setJSON(['error' => $e->getMessage()]);
            }

            $baris = [];
            // semua baris memakai kolom yang sama (syarat insertBatch)
            $dasar = [
                'batch' => $batch, 'jumlah_titik' => $N, 'ulangan_ke' => 1,
                'populasi' => null, 'generasi' => null, 'p_crossover' => null, 'p_mutasi' => null,
                'provider' => $svc->provider(),
            ];

            $u = $nn->urutan($m['jarak']);
            $baris[] = array_merge($dasar, [
                'metode' => 'urutan', 'total_jarak_m' => $u['biaya'],
                'total_durasi_s' => $this->durasiRute($u['rute'], $m['durasi']),
                'waktu_komputasi_ms' => round($u['ms'], 2), 'rute_json' => json_encode($u['rute']),
            ]);
            $k = $nn->jalankan($m['jarak']);
            $baris[] = array_merge($dasar, [
                'metode' => 'nearest_neighbor', 'total_jarak_m' => $k['biaya'],
                'total_durasi_s' => $this->durasiRute($k['rute'], $m['durasi']),
                'waktu_komputasi_ms' => round($k['ms'], 2), 'rute_json' => json_encode($k['rute']),
            ]);

            for ($r = 1; $r <= $ulangan; $r++) {
                $g = $this->bangunGA()->jalankan($m['jarak']);
                $baris[] = array_merge($dasar, [
                    'metode' => 'genetika', 'ulangan_ke' => $r,
                    'populasi' => $params['populasi'], 'generasi' => $params['generasi'],
                    'p_crossover' => $params['pc'], 'p_mutasi' => $params['pm'],
                    'total_jarak_m' => $g['biaya'],
                    'total_durasi_s' => $this->durasiRute($g['rute'], $m['durasi']),
                    'waktu_komputasi_ms' => round($g['ms'], 2), 'rute_json' => json_encode($g['rute']),
                ]);
            }
            $model->insertBatch($baris);
            $ringkasan[] = $this->ringkas($N, $baris, $u['biaya'], $k['biaya']);
        }

        return $this->response->setJSON([
            'batch'     => $batch,
            'provider'  => $svc->provider(),
            'ringkasan' => $ringkasan,
            'dilewati'  => $dilewati,
        ]);
    }

    /** Unduh hasil eksperimen satu batch sebagai Excel */
    public function ekspor()
    {
        if ($this->bukanAdmin()) {
            return redirect()->back();
        }
        $batch = (string) $this->request->getGet('batch');
        $rows = (new RouteExperimentModel())->where('batch', $batch)
            ->orderBy('jumlah_titik')->orderBy('metode')->orderBy('ulangan_ke')->findAll();
        if (!$rows) {
            return redirect()->to('route-optimasi')->with('error', 'Batch tidak ditemukan.');
        }

        $xls = new Spreadsheet();
        $s = $xls->getActiveSheet()->setTitle('Detail');
        $s->fromArray(['Titik', 'Metode', 'Ulangan', 'Populasi', 'Generasi', 'Pc', 'Pm', 'Provider',
            'Jarak (m)', 'Waktu (detik)', 'Komputasi (ms)'], null, 'A1');
        $r = 2;
        foreach ($rows as $x) {
            $s->fromArray([$x['jumlah_titik'], $x['metode'], $x['ulangan_ke'], $x['populasi'], $x['generasi'],
                $x['p_crossover'], $x['p_mutasi'], $x['provider'], $x['total_jarak_m'],
                $x['total_durasi_s'], $x['waktu_komputasi_ms']], null, 'A' . $r++);
        }

        $rs = $xls->createSheet()->setTitle('Ringkasan');
        $rs->fromArray(['Titik', 'Metode', 'Rata-rata (m)', 'Terbaik (m)', 'Terburuk (m)', 'Std dev (m)',
            'Rata-rata komputasi (ms)', 'Hemat vs urutan (%)', 'Hemat vs NN (%)'], null, 'A1');
        $r = 2;
        $per = [];
        foreach ($rows as $x) {
            $per[$x['jumlah_titik']][$x['metode']][] = $x;
        }
        foreach ($per as $N => $metode) {
            $u = $metode['urutan'][0]['total_jarak_m'] ?? 0;
            $k = $metode['nearest_neighbor'][0]['total_jarak_m'] ?? 0;
            foreach ($metode as $nama => $list) {
                $st = $this->statistik(array_column($list, 'total_jarak_m'));
                $rs->fromArray([$N, $nama, round($st['rata']), $st['min'], $st['maks'], round($st['std'], 1),
                    round(array_sum(array_column($list, 'waktu_komputasi_ms')) / count($list), 2),
                    $u ? round(($u - $st['rata']) / $u * 100, 2) : null,
                    $k ? round(($k - $st['rata']) / $k * 100, 2) : null], null, 'A' . $r++);
            }
        }

        $nama = 'eksperimen_rute_' . $batch . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nama . '"');
        (new Xlsx($xls))->save('php://output');
        exit;
    }

    // ----------------------------------------------------------------- helper

    private function parameterGA(): array
    {
        $req = $this->request;
        return [
            'populasi' => max(10, min(500, (int) ($req->getPost('populasi') ?: 100))),
            'generasi' => max(10, min(3000, (int) ($req->getPost('generasi') ?: 500))),
            'pc'       => max(0, min(1, (float) ($req->getPost('pc') ?: 0.8))),
            'pm'       => max(0, min(1, (float) ($req->getPost('pm') ?: 0.2))),
        ];
    }

    private function bangunGA(): GeneticRoute
    {
        $p = $this->parameterGA();
        return new GeneticRoute($p['populasi'], $p['generasi'], $p['pc'], $p['pm']);
    }

    private function durasiRute(array $rute, array $durasi): int
    {
        if (!$rute) {
            return 0;
        }
        $t = $durasi[0][$rute[0]];
        for ($i = 0; $i < count($rute) - 1; $i++) {
            $t += $durasi[$rute[$i]][$rute[$i + 1]];
        }
        return $t + $durasi[$rute[count($rute) - 1]][0];
    }

    private function statistik(array $v): array
    {
        $n = count($v);
        $rata = array_sum($v) / $n;
        $var = 0;
        foreach ($v as $x) {
            $var += ($x - $rata) ** 2;
        }
        return ['rata' => $rata, 'min' => min($v), 'maks' => max($v), 'std' => $n > 1 ? sqrt($var / ($n - 1)) : 0];
    }

    private function ringkas(int $N, array $baris, int $urutan, int $nn): array
    {
        $ga = array_values(array_filter($baris, fn($b) => $b['metode'] === 'genetika'));
        $st = $this->statistik(array_column($ga, 'total_jarak_m'));
        return [
            'titik'        => $N,
            'urutan_m'     => $urutan,
            'nn_m'         => $nn,
            'ga_rata_m'    => round($st['rata']),
            'ga_terbaik_m' => $st['min'],
            'ga_terburuk_m' => $st['maks'],
            'ga_std_m'     => round($st['std'], 1),
            'ga_ms'        => round(array_sum(array_column($ga, 'waktu_komputasi_ms')) / count($ga), 1),
            'hemat_urutan' => $urutan ? round(($urutan - $st['rata']) / $urutan * 100, 2) : 0,
            'hemat_nn'     => $nn ? round(($nn - $st['rata']) / $nn * 100, 2) : 0,
        ];
    }
}
