<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Demande;
use App\Models\Solde;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DemandeController extends Controller
{
    // Vérifier que l'utilisateur possède un compte personnel.
    private function verifierComptePersonnel(Request $request)
    {
        $user = $request->user();

        if (!$user || $user->type_compte !== 'personnel') {
            return response()->json([
                'success' => false,
                'message' => 'Vous devez utiliser un compte personnel pour effectuer cette opération.'
            ], 403);
        }

        if (!$user->agent) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun agent associé à ce compte.'
            ], 404);
        }

        return null;
    }

    // Relations communes pour afficher une demande.
    private function relationsDemande(): array
    {
        return [
            'conge',
            'mission.vehicule',
            'piecesJointes',
            'validations.responsable.agent',
        ];
    }

    // Afficher les demandes de l'utilisateur connecté.
    public function index(Request $request)
    {
        $erreur = $this->verifierComptePersonnel($request);

        if ($erreur) {
            return $erreur;
        }

        $demandes = Demande::with($this->relationsDemande())
            ->where('agent_id', $request->user()->agent_id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des demandes récupérée avec succès.',
            'data' => $demandes
        ], 200);
    }

    // Créer une demande de congé.
    public function storeConge(Request $request)
    {
        $erreur = $this->verifierComptePersonnel($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'type_conge' => ['required', 'string', 'max:255'],
            'date_debut' => ['required', 'date'],
            'date_fin' => [
                'required',
                'date',
                'after_or_equal:date_debut'
            ],
            'nbr_de_jours' => [
                'required',
                'numeric',
                'min:0.01'
            ],
            'adresse_residence' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'motif' => ['nullable', 'string'],
            'remplacant_id' => [
                'nullable',
                'integer',
                'exists:agents,id'
            ],
        ]);

        $demande = DB::transaction(function () use ($request, $validated) {

            // Récupérer et verrouiller le solde de l'agent.
            $solde = Solde::where(
                'agent_id',
                $request->user()->agent_id
            )
                ->lockForUpdate()
                ->first();

            if (!$solde) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun solde de congé n’est configuré pour votre compte. Veuillez contacter l’administration.'
                ], 422);
            }

            // Vérifier le solde disponible.
            if ((float) $solde->solde_disponible < (float) $validated['nbr_de_jours']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Votre solde de congé disponible est insuffisant.',
                    'data' => [
                        'solde_disponible' => $solde->solde_disponible,
                        'jours_demandes' => $validated['nbr_de_jours'],
                    ]
                ], 422);
            }

            // Créer la demande.
            $demande = Demande::create([
                'agent_id' => $request->user()->agent_id,
                'type_demande' => 'conge',
                'statut_demande' => 'en_attente',
            ]);

            // Créer les informations du congé.
            $demande->conge()->create($validated);

            // Important : aucun jour n'est déduit ici.
            // La déduction sera effectuée après la validation finale.

            return $demande->load($this->relationsDemande());
        });

        if ($demande instanceof \Illuminate\Http\JsonResponse) {
            return $demande;
        }

        return response()->json([
            'success' => true,
            'message' => 'Demande de congé créée avec succès. Elle sera transmise à votre responsable pour validation.',
            'data' => $demande
        ], 201);
    }

    // Créer une demande de mission.
    public function storeMission(Request $request)
    {
        $erreur = $this->verifierComptePersonnel($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'objet_mission' => ['required', 'string', 'max:255'],
            'ville_depart' => ['required', 'string', 'max:255'],
            'ville_destination' => ['required', 'string', 'max:255'],
            'date_aller' => ['required', 'date'],
            'date_retour' => [
                'nullable',
                'date',
                'after_or_equal:date_aller'
            ],
            'observations' => ['nullable', 'string'],
            'type_transport' => [
                'required',
                'string',
                Rule::in([
                    'Véhicule de service',
                    'Véhicule personnel',
                    'Transport public',
                ]),
            ],
        ]);

        $demande = DB::transaction(function () use ($request, $validated) {

            $demande = Demande::create([
                'agent_id' => $request->user()->agent_id,
                'type_demande' => 'mission',
                'statut_demande' => 'en_attente',
            ]);

            // Le véhicule sera affecté par le SMC si nécessaire.
            $demande->mission()->create([
                ...$validated,
                'vehicule_id' => null,
                'statut_affectation' => 'en_attente',
            ]);

            return $demande->load($this->relationsDemande());
        });

        return response()->json([
            'success' => true,
            'message' => 'Demande de mission créée avec succès. Elle sera transmise à votre responsable pour validation.',
            'data' => $demande
        ], 201);
    }

    // Consulter une demande personnelle.
    public function show(Request $request, $id)
    {
        $erreur = $this->verifierComptePersonnel($request);

        if ($erreur) {
            return $erreur;
        }

        $demande = Demande::with($this->relationsDemande())
            ->where('agent_id', $request->user()->agent_id)
            ->find($id);

        if (!$demande) {
            return response()->json([
                'success' => false,
                'message' => 'Demande introuvable.'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Demande récupérée avec succès.',
            'data' => $demande
        ], 200);
    }
}