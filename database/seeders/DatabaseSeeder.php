<?php

namespace Database\Seeders;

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
        $this->call([
            RolePermissionSeeder::class,
            UserPermissionSeeder::class,
            ProductTypeSeeder::class,
            CategorySeeder::class,
            BrandSeeder::class,
            ManufacturerSeeder::class,
            MeasurementUnitSeeder::class,
            PresentationSeeder::class,
            PharmaceuticalFormSeeder::class,
            ConcentrationSeeder::class,
        ]);

        $admin = User::firstOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Administrador',
                'password' => Hash::make('password'),
            ]
        );

        $admin->assignRole('super_admin');
    }
}
