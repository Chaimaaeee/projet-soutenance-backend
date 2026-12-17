<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgentApiTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $code, string $role = 'AGENT'): User
    {
        $agent = Agent::create(['matricule' => $code, 'nom' => 'Test', 'prenom' => $code]);
        $agent->solde()->create(['solde_disponible' => 10]);

        return User::create(['agent_id' => $agent->id, 'email' => $code.'@example.org', 'password' => 'password', 'role' => $role, 'type_compte' => $role === 'AGENT' ? 'personnel' : 'gestion']);
    }

    public function test_contact_and_balance_are_personal(): void
    {
        $user = $this->account('a');
        $other = $this->account('b');
        Sanctum::actingAs($user);
        $this->putJson('/api/me/contact', ['telephone' => '0600000000', 'adresse' => 'Nador', 'agent_id' => $other->agent_id])
            ->assertOk()->assertJsonPath('user.agent.adresse', 'Nador')->assertJsonPath('user.agent.solde.solde_disponible', '10.00');
        $this->getJson('/api/soldes/'.$other->agent_id)->assertForbidden();
        $this->assertNull($other->agent->adresse);
    }

    public function test_leave_duration_and_missing_supervisor_account(): void
    {
        $user = $this->account('a');
        $manager = $this->account('b', 'CHEF_SERVICE');
        $manager->agent->update(['responsable_id' => $this->account('c')->agent_id]);
        $user->agent->update(['responsable_id' => $manager->agent_id]);
        Sanctum::actingAs($user);
        $id = $this->postJson('/api/demandes/conge', ['type_conge' => 'Annuel', 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-04', 'nbr_de_jours' => 1, 'remplacant_matricule' => 'b'])
            ->assertSuccessful()->json('data.id');
        $this->assertDatabaseHas('conges', ['demande_id' => $id, 'nbr_de_jours' => 3, 'remplacant_id' => $manager->agent_id]);
        Sanctum::actingAs($manager);
        $this->postJson("/api/validations/$id/accepter")->assertUnprocessable();
        $this->assertDatabaseCount('validations', 0);
        $this->getJson('/api/notifications/non-lues')->assertJsonCount(1, 'data');
        $manager->agent->update(['responsable_id' => null]);
        $this->postJson("/api/validations/$id/accepter")->assertOk();
        $this->assertDatabaseHas('soldes', ['agent_id' => $user->agent_id, 'solde_disponible' => 7]);
        $this->postJson("/api/validations/$id/accepter")->assertUnprocessable();
        $this->assertDatabaseCount('validations', 1);
    }

    public function test_mission_workflow(): void
    {
        $user = $this->account('a');
        $manager = $this->account('b', 'CHEF_SERVICE');
        $smc = $this->account('s', 'SMC');
        $user->agent->update(['responsable_id' => $manager->agent_id]);
        Sanctum::actingAs($user);
        $this->getJson('/api/smc/parc')->assertForbidden();
        $this->getJson('/api/admin/demandes')->assertForbidden();
        $id = $this->postJson('/api/demandes/mission', ['objet_mission' => 'Visite', 'ville_depart' => 'Nador', 'ville_destination' => 'Rabat', 'date_aller' => '2027-01-05', 'date_retour' => '2027-01-06', 'type_transport' => 'Véhicule de service'])->assertSuccessful()->json('data.id');
        Sanctum::actingAs($manager);
        $this->getJson('/api/validations/demandes')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("/api/validations/$id/accepter")->assertOk();
        Sanctum::actingAs($smc);
        $mid = $this->getJson('/api/smc/suivi')->assertOk()->json('data.0.id');
        $vid = $this->postJson('/api/smc/parc', ['matricule' => 'A1', 'marque' => 'Test', 'statut' => 'disponible'])->assertOk()->json('data.id');
        $payload = ['ids' => [$mid], 'vehicule_id' => $vid, 'refus' => false, 'aller' => '2027-01-05', 'retour' => '2027-01-06'];
        $this->postJson('/api/smc/decision', array_replace($payload, ['retour' => '2027-01-05']))->assertUnprocessable();
        $this->assertDatabaseHas('vehicules', ['id' => $vid, 'statut' => 'disponible']);
        $this->postJson('/api/smc/decision', $payload)->assertOk();
        $this->postJson('/api/smc/decision', $payload)->assertUnprocessable();
        Sanctum::actingAs($user);
        $pdf = $this->getJson("/api/demandes/$id/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->getJson('/api/demandes')->assertOk()->assertJsonPath('data.0.mission.vehicule.id', $vid);
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(2, 'data');
        $this->putJson('/api/notifications/tout-lu')->assertOk();
        $this->getJson('/api/notifications/non-lues')->assertJsonCount(0, 'data');
        Sanctum::actingAs($this->account('admin', 'ADMIN'));
        $this->getJson('/api/admin/demandes')->assertOk()->assertJsonPath('data.0.id', $id);
    }

    public function test_local_seed_is_repeatable(): void
    {
        $this->seed();
        $this->seed();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('soldes', 1);
    }

    public function test_admin_updates_status_and_deletes_agent(): void
    {
        $admin = $this->account('admin', 'ADMIN');
        $user = $this->account('a');
        Sanctum::actingAs($admin);
        $url = '/api/users/'.$user->agent_id;
        $payload = ['nom' => 'Test', 'prenom' => 'Ali', 'matricule' => 'a', 'role' => 'AGENT', 'solde_annuel' => 22, 'comptes' => [['type_compte' => 'personnel', 'email' => $user->email, 'password' => null]]];
        $this->putJson($url, $payload + ['situation' => 'Marié(e)'])->assertJsonValidationErrors('situation');
        foreach (['Titulaire', 'Stagiaire'] as $situation) {
            $this->putJson($url, $payload + ['situation' => $situation])->assertOk();
            $this->assertDatabaseHas('agents', ['id' => $user->agent_id, 'situation' => $situation]);
        }
        $this->assertSame($user->password, $user->fresh()->password);
        $this->deleteJson('/api/users/'.$admin->agent_id)->assertForbidden();
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
