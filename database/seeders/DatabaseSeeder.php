<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // TransaksiNovemberSeeder sengaja tidak didaftarkan secara default agar tidak menimpa data
        // Untuk keperluan development/testing lokal, jalankan eksplisit:
        // php artisan db:seed --class=TransaksiNovemberSeeder
        $this->call([
            Transaksi2026Seeder::class,
        ]);
    }
}
