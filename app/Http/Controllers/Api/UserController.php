<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Solde;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    // Vérifier que l'utilisateur connecté est un ADMIN avec un compte gestion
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

    // Afficher la liste des utilisateurs
    public function index(Request $request)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $users = User::with([
            'agent.division',
            'agent.service',
            'agent.solde',
            'agent.responsable',
        ])->get();

        return response()->json([
            'success' => true,
            'message' => 'Liste des utilisateurs récupérée avec succès.',
            'users' => $users,
        ]);
    }

    // Rechercher les responsables selon le rôle et l'affectation
    public function responsables(Request $request)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([
            'role' => [
                'required',
                Rule::in([
                    'AGENT',
                    'CHEF_SERVICE',
                    'CHEF_DIVISION',
                    'ADMIN',
                    'SMC',
                ]),
            ],

            'division_id' => [
                'nullable',
                'exists:divisions,id',
            ],

            'service_id' => [
                'nullable',
                'exists:services,id',
            ],
        ]);

        $roleResponsable = match ($validated['role']) {
            'AGENT', 'ADMIN', 'SMC' => 'CHEF_SERVICE',
            'CHEF_SERVICE' => 'CHEF_DIVISION',
            'CHEF_DIVISION' => 'DIRECTEUR',
        };

        $query = Agent::query()
            ->whereHas('users', function ($q) use ($roleResponsable) {
                $q->where('role', $roleResponsable);
            });

        // Pour AGENT, ADMIN, SMC et CHEF_SERVICE :
        // le responsable doit appartenir à la même division.
        if (in_array($validated['role'], [
            'AGENT',
            'ADMIN',
            'SMC',
            'CHEF_SERVICE',
        ])) {
            if (empty($validated['division_id'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Veuillez sélectionner une division.',
                ], 422);
            }

            $query->where('division_id', $validated['division_id']);
        }

        // Pour AGENT, ADMIN et SMC :
        // le responsable doit appartenir au même service.
        if (in_array($validated['role'], [
            'AGENT',
            'ADMIN',
            'SMC',
        ])) {
            if (empty($validated['service_id'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Veuillez sélectionner un service.',
                ], 422);
            }

            $query->where('service_id', $validated['service_id']);
        }

        $responsables = $query->with([
            'users' => function ($q) {
                $q->where('type_compte', 'gestion');
            },
        ])->get([
            'id',
            'matricule',
            'nom',
            'prenom',
            'division_id',
            'service_id',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Responsables récupérés avec succès.',
            'responsables' => $responsables,
        ]);
    }

    // Créer un nouvel utilisateur
    public function store(Request $request)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        $validated = $request->validate([

            'matricule' => [
                'required',
                'string',
                'unique:agents,matricule',
            ],

            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['required', 'string', 'max:255'],

            'division_id' => [
                'nullable',
                'required_with:service_id',
                'exists:divisions,id',
            ],

            'service_id' => ['nullable', 'exists:services,id'],

            'telephone' => ['nullable', 'string', 'max:20'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'direction' => ['nullable', 'string', 'max:255'],
            'situation' => ['nullable', Rule::in(['Titulaire', 'Stagiaire'])],

            'responsable_id' => [
                'nullable',
                'exists:agents,id',
            ],

            'role' => [
                'required',
                Rule::in([
                    'AGENT',
                    'CHEF_SERVICE',
                    'CHEF_DIVISION',
                    'DIRECTEUR',
                    'ADMIN',
                    'SMC',
                ]),
            ],

            'solde_annuel' => [
                'required_if:role,AGENT,CHEF_SERVICE,CHEF_DIVISION,ADMIN,SMC',
                'nullable',
                'numeric',
                'min:0',
                'max:999.99',
            ],

            'comptes' => [
                'required',
                'array',
                'min:1',
                'max:2',
            ],

            'comptes.*.type_compte' => [
                'required',
                Rule::in(['personnel', 'gestion']),
            ],

            'comptes.*.email' => [
                'required',
                'email',
                'distinct',
                'unique:users,email',
            ],

            'comptes.*.password' => [
                'required',
                'string',
                'min:8',
            ],
        ]);

        // Vérifier les comptes autorisés selon le rôle
        $comptesAttendus = match ($validated['role']) {
            'AGENT' => ['personnel'],
            'DIRECTEUR' => ['gestion'],

            'CHEF_SERVICE',
            'CHEF_DIVISION',
            'ADMIN',
            'SMC' => ['personnel', 'gestion'],
        };

        $comptesRecus = collect($validated['comptes'])
            ->pluck('type_compte')
            ->sort()
            ->values()
            ->all();

        sort($comptesAttendus);

        if ($comptesRecus !== $comptesAttendus) {
            return response()->json([
                'success' => false,
                'message' => 'Les comptes fournis ne correspondent pas au rôle sélectionné.',
            ], 422);
        }

        // Vérifier que le service appartient à la division
        if (! empty($validated['service_id'])) {
            $serviceExiste = DB::table('services')
                ->where('id', $validated['service_id'])
                ->where('division_id', $validated['division_id'])
                ->exists();

            if (! $serviceExiste) {
                return response()->json([
                    'success' => false,
                    'message' => 'Le service sélectionné ne correspond pas à la division.',
                ], 422);
            }
        }

        // Créer l'agent, ses comptes et son solde
        $agent = DB::transaction(function () use ($validated) {

            $agent = Agent::create([
                'matricule' => $validated['matricule'],
                'nom' => $validated['nom'],
                'prenom' => $validated['prenom'],
                'telephone' => $validated['telephone'] ?? null,
                'adresse' => $validated['adresse'] ?? null,
                'direction' => $validated['direction'] ?? null,
                'situation' => $validated['situation'] ?? null,
                'division_id' => $validated['division_id'] ?? null,
                'service_id' => $validated['service_id'] ?? null,
                'responsable_id' => $validated['responsable_id'] ?? null,
            ]);

            // Créer les comptes
            foreach ($validated['comptes'] as $compte) {
                User::create([
                    'agent_id' => $agent->id,
                    'email' => $compte['email'],
                    'password' => $compte['password'],
                    'type_compte' => $compte['type_compte'],
                    'role' => $validated['role'],
                ]);
            }

            // Créer le solde uniquement si un compte personnel existe
            $possedeComptePersonnel = collect($validated['comptes'])
                ->contains('type_compte', 'personnel');

            if ($possedeComptePersonnel) {
                $soldeAnnuel = $validated['solde_annuel'];

                Solde::create([
                    'agent_id' => $agent->id,
                    'solde_annuel' => $soldeAnnuel,
                    'solde_disponible' => $soldeAnnuel,
                    'annee_renouvellement' => now()->year,
                ]);
            }

            return $agent;
        });

        $agent->load([
            'division',
            'service',
            'users',
            'solde',
            'responsable',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur créé avec succès.',
            'agent' => $agent,
        ], 201);
    }

    // Modifier un utilisateur
    public function update(Request $request, Agent $agent)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        if ($request->user()->agent_id === $agent->id) {
            return response()->json([
                'success' => false,
                'message' => 'Vous ne pouvez pas modifier votre propre compte administrateur.',
            ], 403);
        }

        $validated = $request->validate([

            'matricule' => [
                'required',
                'string',
                Rule::unique('agents', 'matricule')->ignore($agent->id),
            ],

            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['required', 'string', 'max:255'],

            'division_id' => [
                'nullable',
                'required_with:service_id',
                'exists:divisions,id',
            ],

            'service_id' => [
                'nullable',
                'exists:services,id',
            ],

            'telephone' => ['nullable', 'string', 'max:20'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'direction' => ['nullable', 'string', 'max:255'],
            'situation' => ['nullable', Rule::in(['Titulaire', 'Stagiaire'])],

            'responsable_id' => [
                'nullable',
                'exists:agents,id',
                Rule::notIn([$agent->id]),
            ],

            'role' => [
                'required',
                Rule::in([
                    'AGENT',
                    'CHEF_SERVICE',
                    'CHEF_DIVISION',
                    'DIRECTEUR',
                    'ADMIN',
                    'SMC',
                ]),
            ],

            'solde_annuel' => [
                'required_if:role,AGENT,CHEF_SERVICE,CHEF_DIVISION,ADMIN,SMC',
                'nullable',
                'numeric',
                'min:0',
                'max:999.99',
            ],

            'comptes' => [
                'required',
                'array',
                'min:1',
                'max:2',
            ],

            'comptes.*.type_compte' => [
                'required',
                'distinct',
                Rule::in(['personnel', 'gestion']),
            ],

            'comptes.*.email' => [
                'required',
                'email',
                'distinct',
            ],

            'comptes.*.password' => [
                'nullable',
                'string',
                'min:8',
            ],
        ]);

        $comptesAttendus = match ($validated['role']) {
            'AGENT' => ['personnel'],
            'DIRECTEUR' => ['gestion'],

            'CHEF_SERVICE',
            'CHEF_DIVISION',
            'ADMIN',
            'SMC' => ['personnel', 'gestion'],
        };

        $comptesRecus = collect($validated['comptes'])
            ->pluck('type_compte')
            ->sort()
            ->values()
            ->all();

        sort($comptesAttendus);

        if ($comptesRecus !== $comptesAttendus) {
            return response()->json([
                'success' => false,
                'message' => 'Les comptes fournis ne correspondent pas au rôle sélectionné.',
            ], 422);
        }

        foreach ($validated['comptes'] as $compte) {

            $emailExiste = User::where('email', $compte['email'])
                ->where('agent_id', '!=', $agent->id)
                ->exists();

            if ($emailExiste) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cette adresse e-mail est déjà utilisée.',
                ], 422);
            }

            $compteExiste = $agent->users()
                ->where('type_compte', $compte['type_compte'])
                ->exists();

            if (! $compteExiste && empty($compte['password'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Un mot de passe est obligatoire pour créer un nouveau compte.',
                ], 422);
            }
        }

        if (! empty($validated['service_id'])) {
            $serviceExiste = DB::table('services')
                ->where('id', $validated['service_id'])
                ->where('division_id', $validated['division_id'])
                ->exists();

            if (! $serviceExiste) {
                return response()->json([
                    'success' => false,
                    'message' => 'Le service sélectionné ne correspond pas à la division.',
                ], 422);
            }
        }

        DB::transaction(function () use ($validated, $agent, $comptesRecus) {

            $agent->update([
                'matricule' => $validated['matricule'],
                'nom' => $validated['nom'],
                'prenom' => $validated['prenom'],
                'telephone' => $validated['telephone'] ?? null,
                'adresse' => array_key_exists('adresse', $validated) ? $validated['adresse'] : $agent->adresse,
                'direction' => array_key_exists('direction', $validated) ? $validated['direction'] : $agent->direction,
                'situation' => $validated['situation'] ?? null,
                'division_id' => $validated['division_id'] ?? null,
                'service_id' => $validated['service_id'] ?? null,
                'responsable_id' => $validated['responsable_id'] ?? null,
            ]);

            foreach ($validated['comptes'] as $compte) {

                $user = $agent->users()
                    ->where('type_compte', $compte['type_compte'])
                    ->first();

                if ($user) {
                    $user->email = $compte['email'];
                    $user->role = $validated['role'];

                    if (! empty($compte['password'])) {
                        $user->password = $compte['password'];
                    }

                    $user->save();

                } else {
                    $agent->users()->create([
                        'email' => $compte['email'],
                        'password' => $compte['password'],
                        'type_compte' => $compte['type_compte'],
                        'role' => $validated['role'],
                    ]);
                }
            }

            $agent->users()
                ->whereNotIn('type_compte', $comptesRecus)
                ->delete();

            $possedeComptePersonnel = in_array(
                'personnel',
                $comptesRecus
            );

            if (
                $possedeComptePersonnel &&
                ! $agent->solde()->exists()
            ) {
                $soldeAnnuel = $validated['solde_annuel'];

                Solde::create([
                    'agent_id' => $agent->id,
                    'solde_annuel' => $soldeAnnuel,
                    'solde_disponible' => $soldeAnnuel,
                    'annee_renouvellement' => now()->year,
                ]);
            }
        });

        $agent->load([
            'division',
            'service',
            'users',
            'solde',
            'responsable',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur modifié avec succès.',
            'agent' => $agent,
        ]);
    }

    // Supprimer un utilisateur
    public function destroy(Request $request, Agent $agent)
    {
        $erreur = $this->verifierAdmin($request);

        if ($erreur) {
            return $erreur;
        }

        if ($request->user()->agent_id === $agent->id) {
            return response()->json([
                'success' => false,
                'message' => 'Vous ne pouvez pas supprimer votre propre compte.',
            ], 403);
        }

        if ($agent->demandes()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Impossible de supprimer cet agent : il possède déjà des demandes.',
            ], 409);
        }

        $agent->delete();

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur supprimé avec succès.',
        ]);
    }
}
