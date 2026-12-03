<?php

namespace App\Models\Sppd;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Renbis extends Model
{
    protected $connection='mysql4';

    // kolom yang boleh diisi dari controller (tambah, ubah, dan impor Excel)
    protected $fillable = ['renbis', 'tahun', 'rkap'];
}
