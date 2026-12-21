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

    public function test_leave_replacement_and_direct_supervisor_approval(): void
    {
        $user = $this->account('a');
        $manager = $this->account('b', 'CHEF_SERVICE');
        $replacement = $this->account('c');
        $manager->agent->update(['responsable_id' => $replacement->agent_id]);
        $user->agent->update(['responsable_id' => $manager->agent_id]);
        Sanctum::actingAs($user);
        $this->getJson('/api/demandes/remplacants')->assertOk()
            ->assertJsonFragment(['id' => $replacement->agent_id, 'nom' => 'Test', 'prenom' => 'c'])
            ->assertJsonMissing(['id' => $user->agent_id]);
        $id = $this->postJson('/api/demandes/conge', ['type_conge' => 'Annuel', 'date_debut' => '2027-01-02', 'date_fin' => '2027-01-04', 'nbr_de_jours' => 1, 'remplacant_id' => $replacement->agent_id])
            ->assertSuccessful()->json('data.id');
        $this->assertDatabaseHas('conges', ['demande_id' => $id, 'nbr_de_jours' => 3, 'remplacant_id' => $replacement->agent_id]);
        Sanctum::actingAs($manager);
        $this->getJson('/api/notifications/non-lues')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.demande.conge.type_conge', 'Annuel')
            ->assertJsonPath('data.0.demande.agent.prenom', 'a');
        $this->postJson("/api/validations/$id/accepter")->assertOk();
        $this->getJson('/api/validations/demandes')->assertJsonPath('data.0.statut_responsable', 'validee');
        $this->assertDatabaseHas('notifications', ['destinataire_id' => $manager->id, 'demande_id' => $id, 'type' => 'validation']);
        $this->assertDatabaseHas('soldes', ['agent_id' => $user->agent_id, 'solde_disponible' => 7]);
        $this->postJson("/api/validations/$id/accepter")->assertUnprocessable();
        $this->assertDatabaseCount('validations', 1);
    }

    public function test_submission_requires_a_direct_supervisor_account(): void
    {
        $agent = $this->account('alone');
        Sanctum::actingAs($agent);
        $this->postJson('/api/demandes/mission', [
            'objet_mission' => 'Visite', 'ville_depart' => 'Nador',
            'ville_destination' => 'Rabat', 'date_aller' => '2027-01-05',
            'type_transport' => 'Transport public',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('demandes', 0);
        $this->assertDatabaseCount('notifications', 0);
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
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(3, 'data');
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
        $payload = ['nom' => 'Test', 'prenom' => 'Ali', 'matricule' => 'a', 'role' => 'AGENT', 'solde_annuel' => 22, 'adresse' => 'Nador', 'direction' => 'Direction régionale', 'comptes' => [['type_compte' => 'personnel', 'email' => $user->email, 'password' => null]]];
        $this->putJson($url, $payload + ['situation' => 'Marié(e)'])->assertJsonValidationErrors('situation');
        foreach (['Titulaire', 'Stagiaire'] as $situation) {
            $this->putJson($url, $payload + ['situation' => $situation])->assertOk();
            $this->assertDatabaseHas('agents', ['id' => $user->agent_id, 'situation' => $situation, 'adresse' => 'Nador', 'direction' => 'Direction régionale']);
        }
        $this->assertSame($user->password, $user->fresh()->password);
        $this->deleteJson('/api/users/'.$admin->agent_id)->assertForbidden();
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_direct_supervisor_history_and_refusal_notifications(): void
    {
        $agent = $this->account('agent');
        $manager = $this->account('chef', 'CHEF_SERVICE');
        $director = $this->account('directeur', 'DIRECTEUR');
        $agent->agent->update(['responsable_id' => $manager->agent_id]);
        $manager->agent->update(['responsable_id' => $director->agent_id]);

        Sanctum::actingAs($agent);
        $mission = [
            'objet_mission' => 'Visite', 'ville_depart' => 'Nador',
            'ville_destination' => 'Rabat', 'date_aller' => '2027-01-05',
            'type_transport' => 'Transport public',
        ];
        $id = $this->postJson('/api/demandes/mission', $mission)->assertCreated()->json('data.id');
        $refusedId = $this->postJson('/api/demandes/mission', $mission)->assertCreated()->json('data.id');

        Sanctum::actingAs($manager);
        $this->postJson("/api/validations/$id/accepter")->assertOk();
        $this->getJson('/api/validations/demandes')
            ->assertJsonFragment(['id' => $id, 'statut_responsable' => 'validee', 'statut_effectif' => 'validee']);
        $this->assertDatabaseHas('notifications', ['destinataire_id' => $manager->id, 'demande_id' => $id, 'type' => 'validation']);
        $this->assertDatabaseHas('notifications', ['destinataire_id' => $agent->id, 'demande_id' => $id, 'type' => 'validation']);

        Sanctum::actingAs($director);
        $this->getJson('/api/validations/demandes')->assertJsonCount(0, 'data');
        $this->postJson("/api/validations/$refusedId/refuser", ['commentaire' => 'Budget'])->assertForbidden();
        Sanctum::actingAs($manager);
        $this->postJson("/api/validations/$refusedId/refuser", ['commentaire' => ' '])->assertUnprocessable();
        $this->postJson("/api/validations/$refusedId/refuser", ['commentaire' => 'Budget insuffisant'])->assertOk();
        $this->assertDatabaseHas('notifications', ['destinataire_id' => $manager->id, 'demande_id' => $refusedId, 'type' => 'refus']);

        Sanctum::actingAs($agent);
        $this->getJson("/api/demandes/$id")->assertJsonPath('data.statut_demande', 'validee');
        $this->getJson("/api/demandes/$refusedId")->assertJsonPath('data.statut_demande', 'refusee')
            ->assertJsonPath('data.motif_refus', 'Budget insuffisant');
        $notification = \App\Models\Notification::where('destinataire_id', $agent->id)
            ->where('demande_id', $refusedId)->where('type', 'refus')->firstOrFail();
        $this->assertStringContainsString('chef Test', $notification->message);
        $this->assertStringContainsString('Budget insuffisant', $notification->message);
    }

    public function test_smc_group_week_and_final_refusal(): void
    {
        $manager = $this->account('manager', 'CHEF_SERVICE');
        $smc = $this->account('smc', 'SMC');
        $ids = [];
        $agents = [];
        foreach (['2027-01-05', '2027-01-07', '2027-01-12', '2027-01-13'] as $i => $day) {
            $agent = $this->account('agent'.$i);
            $agents[] = $agent;
            $agent->agent->update(['responsable_id' => $manager->agent_id]);
            Sanctum::actingAs($agent);
            $id = $this->postJson('/api/demandes/mission', [
                'objet_mission' => 'Visite', 'ville_depart' => 'Nador',
                'ville_destination' => 'Rabat', 'date_aller' => $day,
                'date_retour' => $day, 'type_transport' => 'Véhicule de service',
            ])->assertCreated()->json('data.id');
            Sanctum::actingAs($manager);
            $this->postJson("/api/validations/$id/accepter")->assertOk();
            $ids[] = \App\Models\Mission::where('demande_id', $id)->firstOrFail()->id;
        }

        Sanctum::actingAs($agents[0]);
        $this->getJson('/api/demandes')->assertJsonPath('data.0.statut_effectif', 'validee')
            ->assertJsonPath('data.0.mission.statut_affectation', 'en_attente');
        Sanctum::actingAs($smc);
        $vehicle = $this->postJson('/api/smc/parc', ['matricule' => 'GROUP-1', 'marque' => 'Test', 'statut' => 'disponible'])->assertOk()->json('data.id');
        $payload = ['vehicule_id' => $vehicle, 'refus' => false, 'aller' => '2027-01-05', 'retour' => '2027-01-12'];
        $this->postJson('/api/smc/decision', $payload + ['ids' => [$ids[0], $ids[2]]])->assertUnprocessable();
        $this->assertDatabaseHas('vehicules', ['id' => $vehicle, 'statut' => 'disponible']);
        $group = $this->postJson('/api/smc/decision', $payload + ['ids' => [$ids[0], $ids[1]]])->assertOk()->json('groupe_id');
        $this->assertNotNull($group);
        foreach (array_slice($ids, 0, 2) as $i => $id) {
            $this->assertDatabaseHas('missions', ['id' => $id, 'groupe_id' => $group, 'statut_affectation' => 'affectee', 'vehicule_id' => $vehicle]);
            Sanctum::actingAs($agents[$i]);
            $this->getJson('/api/demandes')->assertJsonPath('data.0.statut_effectif', 'validee');
            $this->assertDatabaseHas('notifications', ['destinataire_id' => $agents[$i]->id, 'type' => 'validation']);
        }

        Sanctum::actingAs($smc);
        $this->postJson('/api/smc/decision', ['ids' => [$ids[2]], 'refus' => true, 'motif' => ' '])->assertUnprocessable();
        $this->postJson('/api/smc/decision', ['ids' => [$ids[2], $ids[3]], 'refus' => true, 'motif' => 'Pas de véhicule'])->assertOk();
        $this->getJson('/api/smc/suivi')->assertJsonCount(4, 'data');
        foreach ([2, 3] as $i) {
            Sanctum::actingAs($agents[$i]);
            $this->getJson('/api/demandes')->assertJsonPath('data.0.statut_demande', 'refusee')
                ->assertJsonPath('data.0.motif_refus', 'Pas de véhicule');
            $this->assertDatabaseHas('notifications', ['destinataire_id' => $agents[$i]->id, 'type' => 'refus']);
        }
        Sanctum::actingAs($this->account('admin', 'ADMIN'));
        $this->getJson('/api/admin/demandes')->assertJsonFragment(['statut_effectif' => 'refusee']);
    }
}
