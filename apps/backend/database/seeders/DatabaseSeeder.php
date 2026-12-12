<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with baseline data.
     */
    public function run(): void
    {
        $this->call(RbacSeeder::class);
        $this->call(SettingsSeeder::class);
        $this->call(ChartOfAccountsSeeder::class);

        $shouldSeedAdmin = ! app()->isProduction() || (bool) env('SEED_DEFAULT_ADMIN', false);

        if (! $shouldSeedAdmin) {
            $this->command?->warn('Skipping default admin seeding in production. Set SEED_DEFAULT_ADMIN=true to create one.');

            return;
        }

        $adminEmail = env('ADMIN_EMAIL', 'admin@spiceroute.dev');
        $adminPassword = env('ADMIN_PASSWORD', 'password');

        $admin = User::firstOrCreate(
            ['email' => $adminEmail],
            [
                'name' => 'Spice Route Admin',
                'password' => Hash::make($adminPassword),
                'email_verified_at' => now(),
            ]
        );

        $ownerRole = Role::query()->where('slug', Role::OWNER)->firstOrFail();
        $admin->roles()->syncWithoutDetaching([$ownerRole->id]);
    }
}
