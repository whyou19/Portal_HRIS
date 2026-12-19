<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Membuat 3 data master departemen
        $it = Department::create([
            'name' => 'Information Technology',
            'code' => 'IT',
        ]);

        $hr = Department::create([
            'name' => 'Human Resources',
            'code' => 'HR',
        ]);

        $finance = Department::create([
            'name' => 'Finance',
            'code' => 'FIN',
        ]);

        // 2. Membuat akun Admin tetap
        User::create([
            'name' => 'Admin Portal',
            'email' => 'admin@portal.test',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'department_id' => $hr->id,
            'leave_quota' => 12,
            'email_verified_at' => now(),
        ]);

        // 3. Membuat akun Karyawan tetap
        User::create([
            'name' => 'Budi Santoso',
            'email' => 'budi@portal.test',
            'password' => Hash::make('password'),
            'role' => 'employee',
            'department_id' => $it->id,
            'leave_quota' => 12,
            'email_verified_at' => now(),
        ]);
    }
}