<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Models\Vehicule;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MissionController extends Controller
{
    // Vérifier que l'utilisateur possède un compte de gestion SMC.
    private function verifierSMC(Request $request)
    {
        $user = $request->user();

        if (
            !$user ||
            $user->type_compte !== 'gestion' ||
            $user->role !== 'SMC'
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Accès réservé au service SMC.'
            ], 403);
        }

        return null;
    }

    // Afficher les missions validées nécessitant un véhicule de service.
    public function index(Request $request)
    {
        $erreur = $this->verifierSMC($request);

        if ($erreur) {
            return $erreur;
        }

        $missions = Mission::with([
            'demande.agent.service',
            'demande.agent.division',
            'demande.validations.responsable.agent',
        ])
            ->where('type_transport', 'Véhicule de service')
            ->whereHas('demande', function ($query) {
                $query->where('statut_demande', 'validee');
            })
            ->where('statut_affectation', 'en_attente')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des missions à traiter récupérée avec succès.',
            'data' => $missions
        ], 200);
    }

    // Afficher les véhicules disponibles.
    public function vehiculesDisponibles(Request $request)
    {
        $erreur = $this->verifierSMC($request);

        if ($erreur) {
            return $erreur;
        }

        $vehicules = Vehicule::where('statut', 'disponible')
            ->orderBy('matricule')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Véhicules disponibles récupérés avec succès.',
            'data' => $vehicules
        ], 200);
    }

    // Affecter un véhicule à une mission.
    public function affecterVehicule(Request $request, $id)
    {
        $erreur = $this->verifierSMC($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'vehicule_id' => [
                'required',
                'integer',
                'exists:vehicules,id'
            ],
        ]);

        return DB::transaction(function () use ($validated, $id) {

            $mission = Mission::with('demande')
                ->lockForUpdate()
                ->find($id);

            if (!$mission) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mission introuvable.'
                ], 404);
            }

            if (
                !$mission->demande ||
                $mission->demande->statut_demande !== 'validee' ||
                $mission->type_transport !== 'Véhicule de service' ||
                $mission->statut_affectation !== 'en_attente'
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cette mission ne peut pas recevoir de véhicule.'
                ], 422);
            }

            $vehicule = Vehicule::where('id', $validated['vehicule_id'])
                ->lockForUpdate()
                ->first();

            if (!$vehicule || $vehicule->statut !== 'disponible') {
                return response()->json([
                    'success' => false,
                    'message' => 'Ce véhicule n est pas disponible.'
                ], 422);
            }

            // Affecter le véhicule à la mission.
            $mission->vehicule_id = $vehicule->id;
            $mission->statut_affectation = 'affectee';
            $mission->save();

            // Mettre à jour le statut du véhicule.
            $vehicule->statut = 'en_mission';
            $vehicule->save();

            // Notifier les comptes personnels du demandeur.
            $comptes = \App\Models\User::where(
                'agent_id',
                $mission->demande->agent_id
            )
                ->where('type_compte', 'personnel')
                ->get();

            foreach ($comptes as $compte) {
                Notification::create([
                    'destinataire_id' => $compte->id,
                    'demande_id' => $mission->demande_id,
                    'message' => 'Un véhicule de service a été affecté à votre mission.',
                    'est_lue' => false,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Véhicule affecté avec succès.',
                'data' => $mission->load('vehicule', 'demande')
            ], 200);
        });
    }
}
