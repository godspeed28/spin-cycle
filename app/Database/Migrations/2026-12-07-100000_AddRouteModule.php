<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Modul optimasi rute jemput-antar (Algoritma Genetika).
 * - Menambah koordinat pada tabel orders
 * - Tabel outlet (titik awal/akhir rute)
 * - Tabel distance_cache (cache jarak & waktu antar titik)
 * - Tabel route_experiments (data hasil pengujian untuk naskah jurnal)
 */
class AddRouteModule extends Migration
{
    public function up()
    {
        // 1. Koordinat pelanggan pada orders
        $this->forge->addColumn('orders', [
            'latitude' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
                'after'      => 'alamat',
            ],
            'longitude' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
                'after'      => 'latitude',
            ],
        ]);

        // 2. Outlet
        $this->forge->addField([
            'id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'nama'      => ['type' => 'VARCHAR', 'constraint' => 100],
            'alamat'    => ['type' => 'TEXT', 'null' => true],
            'latitude'  => ['type' => 'DECIMAL', 'constraint' => '10,7'],
            'longitude' => ['type' => 'DECIMAL', 'constraint' => '10,7'],
            'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('outlet');

        // 3. Cache jarak (satu baris per pasangan titik berarah)
        $this->forge->addField([
            'id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'pair_key'  => ['type' => 'VARCHAR', 'constraint' => 120],
            'provider'  => ['type' => 'VARCHAR', 'constraint' => 20],
            'jarak_m'   => ['type' => 'INT', 'constraint' => 11],
            'durasi_s'  => ['type' => 'INT', 'constraint' => 11],
            'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['pair_key', 'provider']);
        $this->forge->createTable('distance_cache');

        // 4. Hasil eksperimen
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'batch'            => ['type' => 'VARCHAR', 'constraint' => 30],
            'jumlah_titik'     => ['type' => 'INT', 'constraint' => 11],
            'metode'           => ['type' => 'VARCHAR', 'constraint' => 30],
            'ulangan_ke'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'populasi'         => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'generasi'         => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'p_crossover'      => ['type' => 'DECIMAL', 'constraint' => '4,2', 'null' => true],
            'p_mutasi'         => ['type' => 'DECIMAL', 'constraint' => '4,2', 'null' => true],
            'provider'         => ['type' => 'VARCHAR', 'constraint' => 20],
            'total_jarak_m'    => ['type' => 'INT', 'constraint' => 11],
            'total_durasi_s'   => ['type' => 'INT', 'constraint' => 11],
            'waktu_komputasi_ms' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'rute_json'        => ['type' => 'TEXT', 'null' => true],
            'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('route_experiments');
    }

    public function down()
    {
        $this->forge->dropTable('route_experiments', true);
        $this->forge->dropTable('distance_cache', true);
        $this->forge->dropTable('outlet', true);
        $this->forge->dropColumn('orders', ['latitude', 'longitude']);
    }
}
