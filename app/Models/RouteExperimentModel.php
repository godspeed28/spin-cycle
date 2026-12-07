<?php

namespace App\Models;

use CodeIgniter\Model;

class RouteExperimentModel extends Model
{
    protected $table         = 'route_experiments';
    protected $allowedFields = [
        'batch', 'jumlah_titik', 'metode', 'ulangan_ke', 'populasi', 'generasi',
        'p_crossover', 'p_mutasi', 'provider', 'total_jarak_m', 'total_durasi_s',
        'waktu_komputasi_ms', 'rute_json',
    ];
}
