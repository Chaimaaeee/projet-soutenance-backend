<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Demande;
use App\Models\Solde;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DemandeController extends Controller
{
    private function notifyManager(Demande $demande, Request $request): void
    {
        $manager = $demande->agent->responsable?->users()->where('type_compte', 'gestion')->whereIn('role', ['CHEF_SERVICE', 'CHEF_DIVISION', 'DIRECTEUR'])->first();
        abort_unless($manager, 422, 'Aucun compte de gestion pour votre responsable direct. Contactez l’administration.');
        $nom = trim($demande->agent->prenom.' '.$demande->agent->nom);
        $type = $demande->libelleType();
        $demande->notifications()->create([
            'destinataire_id' => $manager->id,
            'message' => $nom.' a soumis une demande : '.$type.'. Veuillez consulter la demande pour la traiter.',
            'type' => 'nouvelle_demande',
        ]);
        $demande->notifications()->create([
            'destinataire_id' => $request->user()->id,
            'message' => 'Votre demande : '.$type.' a été envoyée à votre responsable. Elle est en attente de décision.',
            'type' => 'soumission',
        ]);
    }

    public function remplacants(Request $request)
    {
        if ($erreur = $this->verifierComptePersonnel($request)) {
            return $erreur;
        }

        return response()->json([
            'success' => true,
            'data' => Agent::whereKeyNot($request->user()->agent_id)
                ->whereHas('users', fn ($q) => $q->where('type_compte', 'personnel'))
                ->orderBy('nom')->orderBy('prenom')->get(['id', 'nom', 'prenom']),
        ]);
    }

    // Vérifier que l'utilisateur possède un compte personnel.
    private function verifierComptePersonnel(Request $request)
    {
        $user = $request->user();

        if (! $user || $user->type_compte !== 'personnel') {
            return response()->json([
                'success' => false,
                'message' => 'Vous devez utiliser un compte personnel pour effectuer cette opération.',
            ], 403);
        }

        if (! $user->agent) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun agent associé à ce compte.',
            ], 404);
        }

        return null;
    }

    // Relations communes pour afficher une demande.
    private function relationsDemande(): array
    {
        return [
            'conge.remplacant:id,nom,prenom',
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
            'data' => $demandes,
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
                'after_or_equal:date_debut',
            ],
            'nbr_de_jours' => [
                'required',
                'numeric',
                'min:0.01',
            ],
            'adresse_residence' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'motif' => ['nullable', 'string'],
            'remplacant_matricule' => ['nullable', 'string', 'max:255', 'prohibits:remplacant_id'],
            'remplacant_id' => [
                'nullable',
                'integer',
                'exists:agents,id', Rule::notIn([$request->user()->agent_id]),
            ],
        ]);

        if ($request->filled('remplacant_matricule')) {
            $id = Agent::where('matricule', $validated['remplacant_matricule'])->whereKeyNot($request->user()->agent_id)->value('id');
            abort_unless($id, 422, 'Matricule du remplaçant invalide.');
            $validated['remplacant_id'] = $id;
        }
        unset($validated['remplacant_matricule']);

        // Le formulaire utilise des journées calendaires entières, bornes incluses.
        $debut = $request->date('date_debut')->startOfDay();
        $fin = $request->date('date_fin')->startOfDay();
        $validated['nbr_de_jours'] = (int) $debut->diffInDays($fin) + 1;

        $demande = DB::transaction(function () use ($request, $validated) {

            // Récupérer et verrouiller le solde de l'agent.
            $solde = Solde::where(
                'agent_id',
                $request->user()->agent_id
            )
                ->lockForUpdate()
                ->first();

            if (! $solde) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun solde de congé n’est configuré pour votre compte. Veuillez contacter l’administration.',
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
                    ],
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

            $this->notifyManager($demande, $request);

            return $demande->load($this->relationsDemande());
        });

        if ($demande instanceof JsonResponse) {
            return $demande;
        }

        return response()->json([
            'success' => true,
            'message' => 'Demande de congé créée avec succès. Elle sera transmise à votre responsable pour validation.',
            'data' => $demande,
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
                'after_or_equal:date_aller',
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

            $this->notifyManager($demande, $request);

            return $demande->load($this->relationsDemande());
        });

        return response()->json([
            'success' => true,
            'message' => 'Demande de mission créée avec succès. Elle sera transmise à votre responsable pour validation.',
            'data' => $demande,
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

        if (! $demande) {
            return response()->json([
                'success' => false,
                'message' => 'Demande introuvable.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Demande récupérée avec succès.',
            'data' => $demande,
        ], 200);
    }

    public function pdf(Request $request, int $id)
    {
        if ($error = $this->verifierComptePersonnel($request)) {
            return $error;
        }
        $demande = Demande::with(['agent', 'mission.vehicule', 'conge', 'validations.responsable.agent'])
            ->where('agent_id', $request->user()->agent_id)->where('statut_demande', 'validee')->findOrFail($id);
        abort_if($demande->mission?->type_transport === 'Véhicule de service' && $demande->mission->statut_affectation !== 'affectee', 422, 'La mission attend le traitement du SMC.');
        $pdf = new Dompdf;
        $pdf->loadHtml(view('demande-pdf', compact('demande'))->render(), 'UTF-8');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }
}
