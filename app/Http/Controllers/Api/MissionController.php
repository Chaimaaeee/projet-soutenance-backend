<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Mission;
use App\Models\Vehicule;
use Illuminate\Http\Request;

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
        if ($erreur = $this->verifierSMC($request)) {
            return $erreur;
        }

        $mission = Mission::findOrFail($id);
        $request->merge([
            'ids' => [$mission->id],
            'refus' => false,
            'aller' => $mission->date_aller->toDateString(),
            'retour' => ($mission->date_retour ?? $mission->date_aller)->toDateString(),
        ]);

        return app(MobileController::class)->decision($request);
    }
}
