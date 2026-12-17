<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use Illuminate\Http\Request;

class SoldeController extends Controller
{
    // Afficher le solde d'un agent
    public function show(Request $request, $agentId)
    {
        $user = $request->user();
        abort_unless((string) $user->agent_id === (string) $agentId ||
            ($user->role === 'ADMIN' && $user->type_compte === 'gestion'), 403);
        $agent = Agent::with('solde')->find($agentId);

        // Vérifier si l'agent existe
        if (! $agent) {
            return response()->json([
                'success' => false,
                'message' => 'Agent introuvable.',
            ], 404);
        }

        // Vérifier si le solde existe
        if (! $agent->solde) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun solde disponible pour cet agent.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Solde récupéré avec succès.',
            'data' => [
                'agent_id' => $agent->id,
                'matricule' => $agent->matricule,
                'nom' => $agent->nom,
                'prenom' => $agent->prenom,
                'solde_annuel' => $agent->solde->solde_annuel,
                'solde_disponible' => $agent->solde->solde_disponible,
                'annee_renouvellement' => $agent->solde->annee_renouvellement,
            ],
        ], 200);
    }
}
