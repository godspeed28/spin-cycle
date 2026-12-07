<?php

namespace App\Models;

use CodeIgniter\Model;

class OutletModel extends Model
{
    protected $table         = 'outlet';
    protected $allowedFields = ['nama', 'alamat', 'latitude', 'longitude'];
}
