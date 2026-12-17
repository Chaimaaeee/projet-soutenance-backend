<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Division;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    // Vérifier que l'utilisateur est ADMIN avec un compte de gestion
    private function verifierAdmin(Request $request)
    {
        if (
            $request->user()->role !== 'ADMIN' ||
            $request->user()->type_compte !== 'gestion'
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Accès non autorisé.',
            ], 403);
        }

        return null;
    }

    // Afficher tous les services avec leurs divisions
    public function index(Request $request)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $services = Service::with('division')->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des services récupérée avec succès.',
            'services' => $services,
        ]);
    }

    // Ajouter un service
    public function store(Request $request)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'nom_service' => [
                'required',
                'string',
                'max:255',
            ],
            'division_id' => [
                'required',
                'integer',
                'exists:divisions,id',
            ],
        ]);

        $existe = Service::where('nom_service', $validated['nom_service'])
            ->where('division_id', $validated['division_id'])
            ->exists();

        if ($existe) {
            return response()->json([
                'success' => false,
                'message' => 'Ce service existe déjà dans cette division.',
            ], 422);
        }

        $service = Service::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Service créé avec succès.',
            'service' => $service->load('division'),
        ], 201);
    }

    // Modifier un service
    public function update(Request $request, Service $service)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'nom_service' => [
                'required',
                'string',
                'max:255',
            ],
            'division_id' => [
                'required',
                'integer',
                'exists:divisions,id',
            ],
        ]);

        $existe = Service::where('nom_service', $validated['nom_service'])
            ->where('division_id', $validated['division_id'])
            ->where('id', '!=', $service->id)
            ->exists();

        if ($existe) {
            return response()->json([
                'success' => false,
                'message' => 'Ce service existe déjà dans cette division.',
            ], 422);
        }

        $service->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Service modifié avec succès.',
            'service' => $service->load('division'),
        ]);
    }

    // Supprimer un service
    public function destroy(Request $request, Service $service)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        // Vérifier si le service possède encore des agents
        if ($service->agents()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Impossible de supprimer ce service : il possède encore des agents.',
            ], 409);
        }

        $service->delete();

        return response()->json([
            'success' => true,
            'message' => 'Service supprimé avec succès.',
        ]);
    }
}

