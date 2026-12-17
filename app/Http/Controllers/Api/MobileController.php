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
            ->whereRelation('demande', 'statut_demande', 'validee')->latest()->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function decision(Request $request)
    {
        $this->checkRole($request, 'SMC');
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'refus' => ['required', 'boolean'],
            'motif' => ['required_if:refus,true', 'nullable', 'string', 'max:2000'],
            'vehicule_id' => ['required_if:refus,false', 'nullable', 'integer'],
            'aller' => ['required_if:refus,false', 'nullable', 'date_format:Y-m-d'],
            'retour' => ['required_if:refus,false', 'nullable', 'date_format:Y-m-d', 'after_or_equal:aller'],
        ]);

        return DB::transaction(function () use ($data) {
            $missions = Mission::whereKey($data['ids'])->where('statut_affectation', 'en_attente')
                ->where('type_transport', 'Véhicule de service')->whereRelation('demande', 'statut_demande', 'validee')
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($missions->count() === count($data['ids']), 422, 'Mission indisponible.');
            if (! $data['refus']) {
                $vehicle = Vehicule::lockForUpdate()->findOrFail($data['vehicule_id']);
                abort_unless($vehicle->statut === 'disponible', 422, 'Véhicule indisponible.');
                abort_if(Mission::where('vehicule_id', $vehicle->id)->where('affectation_debut', '<=', $data['retour'])->where('affectation_fin', '>=', $data['aller'])->exists(), 422, 'Véhicule déjà réservé.');
                $vehicle->update(['statut' => 'en_mission']);
            }
            foreach ($missions as $mission) {
                if ($data['refus']) {
                    $mission->statut_affectation = 'refusee';
                    $mission->motif_affectation = $data['motif'];
                    $message = 'Affectation refusée. '.$data['motif'];
                } else {
                    abort_if($mission->ville_depart !== $missions->first()->ville_depart || $mission->ville_destination !== $missions->first()->ville_destination, 422, 'Trajets différents.');
                    abort_if($data['aller'] > $mission->date_aller->toDateString() || $data['retour'] < ($mission->date_retour ?? $mission->date_aller)->toDateString(), 422, 'La période doit couvrir toutes les missions.');
                    $mission->vehicule_id = $vehicle->id;
                    $mission->statut_affectation = 'affectee';
                    $mission->affectation_debut = $data['aller'];
                    $mission->affectation_fin = $data['retour'];
                    $mission->groupe = $missions->count() > 1;
                    $message = 'Véhicule affecté à votre mission. '.$vehicle->matricule;
                }
                $mission->save();
                $user = User::where('agent_id', $mission->demande->agent_id)->where('type_compte', 'personnel')->first();
                if ($user) {
                    Notification::create(['destinataire_id' => $user->id, 'demande_id' => $mission->demande_id, 'message' => $message]);
                }
            }

            return response()->json(['success' => true]);
        });
    }
}
