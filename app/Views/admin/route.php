<?= $this->extend('layout-admin/template'); ?>
<?= $this->section('content'); ?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">

<div class="container">
    <div class="page-inner">
        <div class="pt-2 pb-3">
            <h3 class="fw-bold mb-1"><?= esc($title) ?></h3>
            <p class="text-muted mb-0">
                Optimasi rute jemput-antar dengan Algoritma Genetika.
                Sumber jarak: <span class="badge bg-info"><?= esc($provider) ?></span>
                <?php if ($provider === 'haversine') : ?>
                    <small>(pendekatan garis lurus &times; 1,3; isi <code>DISTANCE_PROVIDER=google</code> dan <code>GOOGLE_MAPS_API_KEY</code> di .env untuk jarak jalan sebenarnya)</small>
                <?php endif; ?>
            </p>
        </div>

        <?php if (session()->getFlashdata('error')) : ?>
            <div class="alert alert-danger"><?= session()->getFlashdata('error') ?></div>
        <?php endif; ?>

        <div class="row">
            <!-- Daftar pesanan + parameter -->
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header"><h4 class="card-title">Pesanan siap dirutekan</h4></div>
                    <div class="card-body">
                        <form method="get" class="row g-2 mb-3">
                            <div class="col-8"><input type="date" name="tanggal" class="form-control" value="<?= esc($tanggal) ?>"></div>
                            <div class="col-4"><button class="btn btn-secondary w-100">Filter</button></div>
                        </form>

                        <div style="max-height:260px; overflow:auto" class="mb-3">
                            <table class="table table-sm">
                                <thead><tr>
                                    <th><input type="checkbox" id="cekSemua" checked></th>
                                    <th>Resi</th><th>Nama</th><th>Status</th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($orders as $o) : ?>
                                    <tr>
                                        <td><input type="checkbox" class="cekOrder" value="<?= (int) $o['id'] ?>" checked></td>
                                        <td><?= esc($o['no_resi']) ?></td>
                                        <td><?= esc($o['nama']) ?></td>
                                        <td><small><?= esc($o['status']) ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$orders) : ?>
                                    <tr><td colspan="4" class="text-muted">Belum ada pesanan berkoordinat berstatus penjemputan/antar. Jalankan <code>php spark db:seed RouteSeeder</code> untuk data simulasi.</td></tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <h6>Parameter Algoritma Genetika</h6>
                        <div class="row g-2 mb-3">
                            <div class="col-6"><label class="form-label small">Populasi</label><input id="populasi" class="form-control" type="number" value="100"></div>
                            <div class="col-6"><label class="form-label small">Generasi</label><input id="generasi" class="form-control" type="number" value="500"></div>
                            <div class="col-6"><label class="form-label small">Prob. crossover</label><input id="pc" class="form-control" type="number" step="0.05" value="0.8"></div>
                            <div class="col-6"><label class="form-label small">Prob. mutasi</label><input id="pm" class="form-control" type="number" step="0.05" value="0.2"></div>
                        </div>
                        <button id="btnHitung" class="btn btn-primary w-100"><i class="fas fa-route"></i> Hitung &amp; Optimasi Rute</button>
                        <div id="pesan" class="mt-2"></div>
                    </div>
                </div>
            </div>

            <!-- Peta + hasil -->
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-body">
                        <div id="peta" style="height:380px; border-radius:6px"></div>
                        <small class="text-muted">Garis menghubungkan titik secara berurutan (bukan geometri jalan).</small>
                        <div class="table-responsive mt-3">
                            <table class="table table-sm" id="tabelHasil" style="display:none">
                                <thead><tr>
                                    <th>Tampilkan</th><th>Metode</th><th>Jarak (km)</th><th>Waktu (menit)</th>
                                    <th>Komputasi (ms)</th><th>Hemat vs urutan</th>
                                </tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Eksperimen -->
        <div class="card">
            <div class="card-header"><h4 class="card-title">Eksperimen (data untuk naskah jurnal)</h4></div>
            <div class="card-body">
                <p class="text-muted">
                    Menjalankan Genetika berulang kali pada beberapa jumlah titik, membandingkannya dengan urutan pesanan dan
                    Nearest Neighbor, lalu menyimpan hasilnya di tabel <code>route_experiments</code>.
                    Parameter GA mengikuti isian di atas.
                </p>
                <div class="row g-2 mb-3">
                    <div class="col-md-5"><label class="form-label small">Skenario jumlah titik (pisahkan koma)</label><input id="skenario" class="form-control" value="10,20,30,50"></div>
                    <div class="col-md-3"><label class="form-label small">Pengulangan GA</label><input id="ulangan" class="form-control" type="number" value="30"></div>
                    <div class="col-md-4 d-flex align-items-end"><button id="btnEksperimen" class="btn btn-success w-100"><i class="fas fa-flask"></i> Jalankan Eksperimen</button></div>
                </div>
                <div id="pesanEks"></div>
                <div class="table-responsive">
                    <table class="table table-sm" id="tabelEks" style="display:none">
                        <thead><tr>
                            <th>Titik</th><th>Urutan (m)</th><th>NN (m)</th><th>GA rata-rata (m)</th>
                            <th>GA terbaik</th><th>GA terburuk</th><th>Std</th><th>Komputasi (ms)</th>
                            <th>Hemat vs urutan</th><th>Hemat vs NN</th>
                        </tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <a id="linkEkspor" class="btn btn-outline-success btn-sm" style="display:none"><i class="fas fa-file-excel"></i> Unduh Excel</a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<?php if ($jsKey) : ?>
<script src="https://maps.googleapis.com/maps/api/js?key=<?= esc($jsKey, 'url') ?>&callback=initGoogle&loading=async" async defer></script>
<?php endif; ?>

<script>
(function () {
    const PAKAI_GOOGLE = <?= $jsKey ? 'true' : 'false' ?>;
    const OUTLET = <?= json_encode($outlet ? ['lat' => (float) $outlet['latitude'], 'lng' => (float) $outlet['longitude']] : ['lat' => -6.9932, 'lng' => 110.4203]) ?>;
    const CSRF = {name: '<?= csrf_token() ?>', value: '<?= csrf_hash() ?>'};
    const URL_HITUNG = '<?= base_url('route/hitung') ?>';
    const URL_EKS = '<?= base_url('route/eksperimen') ?>';
    const URL_EKSPOR = '<?= base_url('route/ekspor') ?>';

    let hasilTerakhir = null, peta = null, lapisan = [];

    // ---------- adapter peta: Google Maps bila ada key, selain itu Leaflet ----------
    function bangunPeta() {
        if (PAKAI_GOOGLE && window.google && google.maps) {
            peta = {tipe: 'google', m: new google.maps.Map(document.getElementById('peta'), {center: OUTLET, zoom: 12})};
        } else if (!PAKAI_GOOGLE) {
            const m = L.map('peta').setView([OUTLET.lat, OUTLET.lng], 12);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {attribution: '&copy; OpenStreetMap'}).addTo(m);
            peta = {tipe: 'leaflet', m: m};
        }
    }
    window.initGoogle = bangunPeta;
    if (!PAKAI_GOOGLE) { document.addEventListener('DOMContentLoaded', bangunPeta); }

    function bersihkan() {
        lapisan.forEach(x => peta.tipe === 'google' ? x.setMap(null) : peta.m.removeLayer(x));
        lapisan = [];
    }

    function gambar(hasil, outlet) {
        if (!peta) return;
        bersihkan();
        const jalur = [outlet].concat(hasil.rute).concat([outlet]);
        const batas = [];
        jalur.forEach((p, i) => {
            const label = (i === 0 || i === jalur.length - 1) ? 'O' : String(i);
            batas.push([p.lat, p.lng]);
            if (i === jalur.length - 1) return;
            if (peta.tipe === 'google') {
                lapisan.push(new google.maps.Marker({position: p, map: peta.m, label: label, title: p.nama || 'Outlet'}));
            } else {
                lapisan.push(L.marker([p.lat, p.lng]).addTo(peta.m).bindTooltip(label + (p.nama ? ' - ' + p.nama : ' - Outlet'), {permanent: false}));
            }
        });
        if (peta.tipe === 'google') {
            lapisan.push(new google.maps.Polyline({path: jalur.map(p => ({lat: p.lat, lng: p.lng})), map: peta.m, strokeColor: '#1572e8', strokeWeight: 3}));
            const b = new google.maps.LatLngBounds(); jalur.forEach(p => b.extend({lat: p.lat, lng: p.lng})); peta.m.fitBounds(b);
        } else {
            lapisan.push(L.polyline(batas, {color: '#1572e8', weight: 3}).addTo(peta.m));
            peta.m.fitBounds(batas);
        }
    }

    // ---------- util ----------
    function formData(extra) {
        const f = new FormData();
        f.append(CSRF.name, CSRF.value);
        ['populasi', 'generasi', 'pc', 'pm'].forEach(k => f.append(k, document.getElementById(k).value));
        Object.keys(extra || {}).forEach(k => {
            (Array.isArray(extra[k]) ? extra[k] : [extra[k]]).forEach(v => f.append(Array.isArray(extra[k]) ? k + '[]' : k, v));
        });
        return f;
    }
    function tampil(el, tipe, teks) { el.innerHTML = teks ? '<div class="alert alert-' + tipe + ' py-2">' + teks + '</div>' : ''; }
    const km = m => (m / 1000).toFixed(2);
    const mnt = s => (s / 60).toFixed(1);

    // ---------- hitung ----------
    document.getElementById('cekSemua').addEventListener('change', e => {
        document.querySelectorAll('.cekOrder').forEach(c => c.checked = e.target.checked);
    });

    document.getElementById('btnHitung').addEventListener('click', async () => {
        const ids = [...document.querySelectorAll('.cekOrder:checked')].map(c => c.value);
        const pesan = document.getElementById('pesan');
        tampil(pesan, 'info', 'Menghitung rute...');
        try {
            const r = await fetch(URL_HITUNG, {method: 'POST', body: formData({order_ids: ids})});
            const j = await r.json();
            if (!r.ok) { tampil(pesan, 'danger', j.error || 'Gagal menghitung.'); return; }
            tampil(pesan, '', '');
            hasilTerakhir = j;
            const tb = document.querySelector('#tabelHasil tbody');
            tb.innerHTML = '';
            j.hasil.forEach((h, i) => {
                const tr = document.createElement('tr');
                tr.innerHTML = '<td><input type="radio" name="tampil" ' + (h.kode === 'ga' ? 'checked' : '') + '></td>'
                    + '<td>' + h.metode + '</td><td>' + km(h.jarak_m) + '</td><td>' + mnt(h.durasi_s) + '</td>'
                    + '<td>' + h.ms + '</td><td>' + (h.kode === 'urutan' ? '-' : h.hemat_persen + '%') + '</td>';
                tr.querySelector('input').addEventListener('change', () => gambar(h, j.outlet));
                tb.appendChild(tr);
            });
            document.getElementById('tabelHasil').style.display = '';
            gambar(j.hasil.find(h => h.kode === 'ga'), j.outlet);
        } catch (e) { tampil(pesan, 'danger', 'Terjadi kesalahan: ' + e.message); }
    });

    // ---------- eksperimen ----------
    document.getElementById('btnEksperimen').addEventListener('click', async () => {
        const pesan = document.getElementById('pesanEks');
        tampil(pesan, 'info', 'Eksperimen berjalan, mohon tunggu...');
        try {
            const r = await fetch(URL_EKS, {method: 'POST', body: formData({
                skenario: document.getElementById('skenario').value,
                ulangan: document.getElementById('ulangan').value
            })});
            const j = await r.json();
            if (!r.ok) { tampil(pesan, 'danger', j.error || 'Gagal.'); return; }
            const tb = document.querySelector('#tabelEks tbody');
            tb.innerHTML = '';
            j.ringkasan.forEach(s => {
                tb.insertAdjacentHTML('beforeend', '<tr><td>' + s.titik + '</td><td>' + s.urutan_m + '</td><td>' + s.nn_m
                    + '</td><td>' + s.ga_rata_m + '</td><td>' + s.ga_terbaik_m + '</td><td>' + s.ga_terburuk_m
                    + '</td><td>' + s.ga_std_m + '</td><td>' + s.ga_ms + '</td><td>' + s.hemat_urutan
                    + '%</td><td>' + s.hemat_nn + '%</td></tr>');
            });
            document.getElementById('tabelEks').style.display = '';
            const a = document.getElementById('linkEkspor');
            a.href = URL_EKSPOR + '?batch=' + j.batch; a.style.display = '';
            tampil(pesan, 'success', 'Selesai (batch ' + j.batch + ', sumber jarak: ' + j.provider + ').'
                + (j.dilewati.length ? ' Dilewati (data tidak cukup): ' + j.dilewati.join(', ') : ''));
        } catch (e) { tampil(pesan, 'danger', 'Terjadi kesalahan: ' + e.message); }
    });
})();
</script>

<?= $this->endSection(); ?>
