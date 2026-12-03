<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data awal: dua akun uji. Dataset, preprocessing, dan model dibuat dari sistem
 * (unggah dataset → preprocessing → pelatihan), bukan dari berkas bawaan.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(['email' => 'analis@churn.test'], ['name' => 'Analis Data (uji)', 'password_hash' => 'rahasia123', 'role' => User::ROLE_ANALIS]);
        User::firstOrCreate(['email' => 'manajer@churn.test'], ['name' => 'Manajer Bank (uji)', 'password_hash' => 'rahasia123', 'role' => User::ROLE_MANAJER]);
    }
}
