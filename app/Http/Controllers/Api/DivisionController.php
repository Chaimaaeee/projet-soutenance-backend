<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Division;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DivisionController extends Controller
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

    // Afficher toutes les divisions avec leurs services
    public function index(Request $request)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $divisions = Division::with('services')->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des divisions récupérée avec succès.',
            'divisions' => $divisions,
        ]);
    }

    // Ajouter une division
    public function store(Request $request)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'nom_division' => [
                'required',
                'string',
                'max:255',
                'unique:divisions,nom_division',
            ],
        ]);

        $division = Division::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Division créée avec succès.',
            'division' => $division,
        ], 201);
    }

    // Modifier une division
    public function update(Request $request, Division $division)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'nom_division' => [
                'required',
                'string',
                'max:255',
                Rule::unique('divisions', 'nom_division')
                    ->ignore($division->id),
            ],
        ]);

        $division->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Division modifiée avec succès.',
            'division' => $division,
        ]);
    }

    // Supprimer une division
    public function destroy(Request $request, Division $division)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        // Vérifier si la division possède encore des services ou des agents
        if (
            $division->services()->exists() ||
            $division->agents()->exists()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Impossible de supprimer cette division : elle possède encore des services ou des agents.',
            ], 409);
        }

        $division->delete();

        return response()->json([
            'success' => true,
            'message' => 'Division supprimée avec succès.',
        ]);
    }
}
