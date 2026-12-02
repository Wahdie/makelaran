<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $connection = 'db_makelaran';

    protected $table = 'product';

    protected $fillable = [
        'nama_barang',
    ];
}
