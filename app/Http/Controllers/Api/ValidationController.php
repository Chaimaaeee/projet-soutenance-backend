<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Demande;
use App\Models\Notification;
use App\Models\Solde;
use App\Models\User;
use App\Models\Validation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ValidationController extends Controller
{
    // Vérifier que l'utilisateur possède un compte de gestion autorisé.
    private function verifierResponsable(Request $request)
    {
        $user = $request->user();

        if (
            ! $user ||
            $user->type_compte !== 'gestion' ||
            ! in_array($user->role, [
                'CHEF_SERVICE',
                'CHEF_DIVISION',
                'DIRECTEUR',
            ])
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Vous n êtes pas autorisé à effectuer cette validation.',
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

    // Déterminer le prochain responsable hiérarchique.
    private function responsableAttendu(Demande $demande)
    {
        $derniereValidation = $demande->validations
            ->sortByDesc('id')
            ->first();

        if ($derniereValidation) {
            return $derniereValidation->responsable
                ?->agent
                ?->responsable_id;
        }

        return $demande->agent?->responsable_id;
    }

    // Envoyer une notification à un utilisateur.
    private function notifier(
        int $destinataireId,
        int $demandeId,
        string $message
    ): void {
        Notification::create([
            'destinataire_id' => $destinataireId,
            'demande_id' => $demandeId,
            'message' => $message,
            'est_lue' => false,
        ]);
    }

    // Notifier le demandeur.
    private function notifierDemandeur(
        Demande $demande,
        string $message
    ): void {
        $comptes = User::where('agent_id', $demande->agent_id)
            ->where('type_compte', 'personnel')
            ->get();

        foreach ($comptes as $compte) {
            $this->notifier(
                $compte->id,
                $demande->id,
                $message
            );
        }
    }

    // Afficher les demandes en attente du responsable connecté.
    public function index(Request $request)
    {
        $erreur = $this->verifierResponsable($request);

        if ($erreur) {
            return $erreur;
        }

        $demandes = Demande::with([
            'agent.service',
            'agent.division', 'agent.solde',
            'conge.remplacant:id,nom,prenom',
            'mission.vehicule',
            'piecesJointes',
            'validations.responsable.agent',
        ])
            ->where('statut_demande', 'en_attente')
            ->latest()
            ->get()
            ->filter(function ($demande) use ($request) {
                return (int) $this->responsableAttendu($demande)
                    === (int) $request->user()->agent_id;
            })
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Demandes en attente récupérées avec succès.',
            'data' => $demandes,
        ], 200);
    }

    // Accepter une demande.
    public function accepter(Request $request, $id)
    {
        $erreur = $this->verifierResponsable($request);

        if ($erreur) {
            return $erreur;
        }

        $request->validate([
            'commentaire' => ['nullable', 'string'],
        ]);

        return DB::transaction(function () use ($request, $id) {

            $demande = Demande::with([
                'agent',
                'conge',
                'mission',
                'validations.responsable.agent',
            ])
                ->lockForUpdate()
                ->find($id);

            if (! $demande) {
                return response()->json([
                    'success' => false,
                    'message' => 'Demande introuvable.',
                ], 404);
            }

            if ($demande->statut_demande !== 'en_attente') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cette demande a déjà été traitée.',
                ], 422);
            }

            // Vérifier que l'utilisateur est le responsable attendu.
            $responsableId = $this->responsableAttendu($demande);

            if ((int) $responsableId !== (int) $request->user()->agent_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cette demande ne vous est pas destinée.',
                ], 403);
            }

            $agentResponsable = $request->user()->agent;

            // Le responsable suivant est le supérieur du responsable actuel.
            $prochainAgentId = $agentResponsable->responsable_id;

            // Si aucun supérieur n'existe, la validation est finale.
            $validationFinale = ! $prochainAgentId;

            // Vérifier le solde avant la validation finale d'un congé.
            $solde = null;

            if ($validationFinale && $demande->type_demande === 'conge') {
                $solde = Solde::where('agent_id', $demande->agent_id)
                    ->lockForUpdate()
                    ->first();

                if (! $solde) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Aucun solde de congé n est configuré pour cet agent.',
                    ], 422);
                }

                if (
                    (float) $solde->solde_disponible <
                    (float) $demande->conge->nbr_de_jours
                ) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Le solde disponible est devenu insuffisant.',
                    ], 422);
                }
            }

            if (! $validationFinale) {

                // Chercher le compte de gestion du responsable suivant.
                $prochainResponsable = User::where(
                    'agent_id',
                    $prochainAgentId
                )
                    ->where('type_compte', 'gestion')
                    ->whereIn('role', [
                        'CHEF_SERVICE',
                        'CHEF_DIVISION',
                        'DIRECTEUR',
                    ])
                    ->first();

                if (! $prochainResponsable) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Le compte de gestion du responsable suivant est introuvable.',
                    ], 422);
                }

            }

            // Enregistrer la décision du responsable.
            Validation::create([
                'demande_id' => $demande->id,
                'responsable_id' => $request->user()->id,
                'decision' => 'validee',
                'commentaire' => $request->commentaire,
                'date_decision' => now(),
            ]);

            if (! $validationFinale) {
                $this->notifier(
                    $prochainResponsable->id,
                    $demande->id,
                    'Une demande nécessite votre validation.'
                );

                return response()->json([
                    'success' => true,
                    'message' => 'Demande acceptée et transmise au responsable suivant.',
                    'data' => $demande->fresh([
                        'validations.responsable.agent',
                    ]),
                ], 200);
            }

            // La validation hiérarchique est terminée.
            $demande->statut_demande = 'validee';
            $demande->save();

            // Déduire les jours uniquement après la validation finale.
            if ($demande->type_demande === 'conge') {
                $solde->solde_disponible =
                    (float) $solde->solde_disponible -
                    (float) $demande->conge->nbr_de_jours;

                $solde->save();
            }

            // Si la mission nécessite un véhicule de service,
            // prévenir les comptes de gestion SMC.
            if (
                $demande->type_demande === 'mission' &&
                $demande->mission &&
                $demande->mission->type_transport === 'Véhicule de service'
            ) {
                $comptesSMC = User::where('role', 'SMC')
                    ->where('type_compte', 'gestion')
                    ->get();

                foreach ($comptesSMC as $compteSMC) {
                    $this->notifier(
                        $compteSMC->id,
                        $demande->id,
                        'Une mission validée nécessite l affectation d un véhicule de service.'
                    );
                }
            }

            $this->notifierDemandeur(
                $demande,
                'Votre demande a été validée définitivement.'
            );

            return response()->json([
                'success' => true,
                'message' => 'Demande validée définitivement.',
                'data' => $demande->fresh([
                    'conge',
                    'mission',
                    'validations.responsable.agent',
                ]),
            ], 200);
        });
    }

    // Refuser une demande.
    public function refuser(Request $request, $id)
    {
        $erreur = $this->verifierResponsable($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'commentaire' => ['required', 'string', 'max:2000'],
        ]);

        return DB::transaction(function () use (
            $request,
            $id,
            $validated
        ) {

            $demande = Demande::with([
                'agent',
                'validations.responsable.agent',
            ])
                ->lockForUpdate()
                ->find($id);

            if (! $demande) {
                return response()->json([
                    'success' => false,
                    'message' => 'Demande introuvable.',
                ], 404);
            }

            if ($demande->statut_demande !== 'en_attente') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cette demande a déjà été traitée.',
                ], 422);
            }

            // Vérifier que l'utilisateur est le responsable attendu.
            $responsableId = $this->responsableAttendu($demande);

            if ((int) $responsableId !== (int) $request->user()->agent_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cette demande ne vous est pas destinée.',
                ], 403);
            }

            // Enregistrer le refus.
            Validation::create([
                'demande_id' => $demande->id,
                'responsable_id' => $request->user()->id,
                'decision' => 'refusee',
                'commentaire' => $validated['commentaire'],
                'date_decision' => now(),
            ]);

            $demande->statut_demande = 'refusee';
            $demande->motif_refus = $validated['commentaire'];
            $demande->save();

            // Informer le demandeur.
            $this->notifierDemandeur(
                $demande,
                'Votre demande a été refusée. Motif : '.
                $validated['commentaire']
            );

            return response()->json([
                'success' => true,
                'message' => 'Demande refusée avec succès.',
                'data' => $demande->fresh([
                    'validations.responsable.agent',
                ]),
            ], 200);
        });
    }
}
