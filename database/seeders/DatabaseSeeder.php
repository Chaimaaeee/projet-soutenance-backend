<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || User::where('email', 'test@example.com')->exists()) {
            return;
        }
        $manager = User::factory()->create(['role' => 'CHEF_SERVICE', 'type_compte' => 'gestion']);
        $user = User::factory()->create(['email' => 'test@example.com']);
        $user->agent->update(['responsable_id' => $manager->agent_id]);
        $user->agent->solde()->create(['solde_disponible' => 22, 'solde_annuel' => 22]);
    }
}
