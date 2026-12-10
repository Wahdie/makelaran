<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * Database connection used by model.
     * Note: strictly read-only schema on db_wamb.
     */
    protected $connection = 'db_wamb';

    /**
     * Table name.
     */
    protected $table = 'store';

    /**
     * The primary key associated with the table.
     */
    protected $primaryKey = 'id';

    /**
     * Indicates if the model should be timestamped.
     */
    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'password',
        'nama_toko',
        'store_call',
        'kode_toko',
        'kode_toko_str',
        'nip_kpltoko',
        'alamat_toko',
        'telp',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Pastikan Laravel tidak pernah menulis remember_token ke db_wamb.store (read-only).
     */
    public function getRememberTokenName(): ?string
    {
        return null;
    }

    /**
     * Get the password for the user.
     */
    public function getAuthPassword()
    {
        return $this->password;
    }
}
