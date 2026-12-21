<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Demande;
use App\Models\Mission;
use App\Models\Notification;
use App\Models\User;
use App\Models\Vehicule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class MobileController extends Controller
{
    private function checkRole(Request $request, string $role): void
    {
        abort_unless($request->user()->type_compte === 'gestion' && $request->user()->role === $role, 403);
    }

    public function demandes(Request $request)
    {
        $this->checkRole($request, 'ADMIN');

        return response()->json(['success' => true, 'data' => Demande::with([
            'agent:id,matricule,nom,prenom,service_id,division_id', 'agent.service', 'agent.division',
            'conge:id,demande_id,type_conge,date_debut,date_fin', 'mission.vehicule',
        ])->latest()->get()]);
    }

    public function parc(Request $request)
    {
        $this->checkRole($request, 'SMC');

        return response()->json(['success' => true, 'data' => Vehicule::orderBy('matricule')->get()]);
    }

    public function vehicle(Request $request, ?int $id = null)
    {
        $this->checkRole($request, 'SMC');

        return DB::transaction(function () use ($id, $request) {
            $vehicle = $id === null ? new Vehicule : Vehicule::lockForUpdate()->findOrFail($id);
            if ($request->isMethod('delete')) {
                abort_if($vehicle->statut === 'en_mission' || $vehicle->missions()->exists(), 422, 'Véhicule lié à une mission.');
                $vehicle->delete();

                return response()->json(['success' => true]);
            }
            $data = $request->validate([
                'matricule' => ['required', 'string', 'max:255', Rule::unique('vehicules')->ignore($vehicle)],
                'marque' => ['required', 'string', 'max:255'],
                'modele' => ['nullable', 'string', 'max:255'],
                'statut' => ['required', Rule::in(['disponible', 'en_mission', 'en_maintenance'])],
            ]);
            $vehicle->fill($data)->save();

            return response()->json(['success' => true, 'data' => $vehicle]);
        });
    }

    public function missions(Request $request)
    {
        $this->checkRole($request, 'SMC');
        $rows = Mission::with(['demande.agent:id,matricule,nom,prenom', 'vehicule'])
            ->where('type_transport', 'Véhicule de service')
            ->where(function ($q) {
                $q->whereRelation('demande', 'statut_demande', 'validee')
                    ->orWhere('statut_affectation', 'refusee');
            })->latest()->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function decision(Request $request)
    {
        $this->checkRole($request, 'SMC');
        if (is_string($request->input('motif'))) {
            $request->merge(['motif' => trim($request->input('motif'))]);
        }
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'refus' => ['required', 'boolean'],
            'motif' => ['required_if:refus,true', 'nullable', 'string', 'max:2000'],
            'vehicule_id' => ['required_if:refus,false', 'nullable', 'integer', 'exists:vehicules,id'],
            'aller' => ['required_if:refus,false', 'nullable', 'date_format:Y-m-d'],
            'retour' => ['required_if:refus,false', 'nullable', 'date_format:Y-m-d', 'after_or_equal:aller'],
        ]);

        return DB::transaction(function () use ($data, $request) {
            $agentSMC = $request->user()->agent;
            $nomSMC = $agentSMC ? trim($agentSMC->prenom.' '.$agentSMC->nom).' (SMC)' : 'le SMC';
            $missions = Mission::whereKey($data['ids'])->where('statut_affectation', 'en_attente')
                ->where('type_transport', 'Véhicule de service')->whereRelation('demande', 'statut_demande', 'validee')
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($missions->count() === count($data['ids']), 422, 'Mission indisponible.');
            $main = $missions->first();
            $normaliser = fn ($ville) => Str::lower(trim($ville));
            $groupeId = $missions->count() > 1 ? (string) Str::uuid() : null;
            foreach ($missions as $mission) {
                abort_if(
                    $normaliser($mission->ville_depart) !== $normaliser($main->ville_depart)
                    || $normaliser($mission->ville_destination) !== $normaliser($main->ville_destination)
                    || $mission->date_aller->format('o-W') !== $main->date_aller->format('o-W'),
                    422, 'Le regroupement exige le même trajet et la même semaine de départ.'
                );
            }
            if (! $data['refus']) {
                $vehicle = Vehicule::lockForUpdate()->findOrFail($data['vehicule_id']);
                abort_unless($vehicle->statut === 'disponible', 422, 'Véhicule indisponible.');
                abort_if(Mission::where('vehicule_id', $vehicle->id)
                    ->where('statut_affectation', 'affectee')
                    ->whereRaw('COALESCE(affectation_debut, date_aller) <= ?', [$data['retour']])
                    ->whereRaw('COALESCE(affectation_fin, date_retour, date_aller) >= ?', [$data['aller']])
                    ->exists(), 422, 'Véhicule déjà réservé.');
                $vehicle->update(['statut' => 'en_mission']);
            }
            foreach ($missions as $mission) {
                $mission->groupe = $groupeId !== null;
                $mission->groupe_id = $groupeId;
                if ($data['refus']) {
                    $mission->statut_affectation = 'refusee';
                    $mission->motif_affectation = $data['motif'];
                    $mission->demande->update(['statut_demande' => 'refusee', 'motif_refus' => $data['motif']]);
                    $message = 'Votre mission a été refusée par '.$nomSMC.'. Motif : '.$data['motif'];
                } else {
                    abort_if($data['aller'] > $mission->date_aller->toDateString() || $data['retour'] < ($mission->date_retour ?? $mission->date_aller)->toDateString(), 422, 'La période doit couvrir toutes les missions.');
                    $mission->vehicule_id = $vehicle->id;
                    $mission->statut_affectation = 'affectee';
                    $mission->affectation_debut = $data['aller'];
                    $mission->affectation_fin = $data['retour'];
                    $mission->demande->update(['statut_demande' => 'validee', 'motif_refus' => null]);
                    $message = 'Votre mission a été validée par '.$nomSMC.'. Véhicule affecté : '.$vehicle->matricule.' — '.$vehicle->marque
                        .'. Départ : '.$data['aller'].', retour : '.$data['retour'].'.';
                }
                if ($groupeId !== null) {
                    $message .= ' Traitement groupé de '.count($missions).' missions.';
                }
                $mission->save();
                foreach (User::where('agent_id', $mission->demande->agent_id)->where('type_compte', 'personnel')->get() as $user) {
                    Notification::create([
                        'destinataire_id' => $user->id,
                        'demande_id' => $mission->demande_id,
                        'message' => $message,
                        'type' => $data['refus'] ? 'refus' : 'validation',
                    ]);
                }
            }

            return response()->json(['success' => true, 'groupe_id' => $groupeId]);
        });
    }
}
