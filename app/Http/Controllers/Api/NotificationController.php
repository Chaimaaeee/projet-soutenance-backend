<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    // Vérifier que l'utilisateur est connecté
    private function verifierUtilisateur(Request $request)
    {
        if (!$request->user()) {
            return response()->json([
                'success' => false,
                'message' => 'Utilisateur non authentifié.'
            ], 401);
        }

        return null;
    }

    // Consulter les notifications de l'utilisateur connecté
    public function index(Request $request)
    {
        $erreur = $this->verifierUtilisateur($request);

        if ($erreur) {
            return $erreur;
        }

        $notifications = Notification::where(
            'destinataire_id',
            $request->user()->id
        )
            ->with(['demande.mission', 'demande.agent:id,nom,prenom', 'demande.conge:id,demande_id,type_conge'])
            ->latest('date_envoi')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Notifications récupérées avec succès.',
            'data' => $notifications
        ], 200);
    }

    // Consulter uniquement les notifications non lues
    public function nonLues(Request $request)
    {
        $erreur = $this->verifierUtilisateur($request);

        if ($erreur) {
            return $erreur;
        }

        $notifications = Notification::where(
            'destinataire_id',
            $request->user()->id
        )
            ->where('est_lue', false)
            ->with(['demande.mission', 'demande.agent:id,nom,prenom', 'demande.conge:id,demande_id,type_conge'])
            ->latest('date_envoi')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Notifications non lues récupérées avec succès.',
            'data' => $notifications
        ], 200);
    }

    // Marquer une notification comme lue
    public function marquerCommeLue(Request $request, $id)
    {
        $erreur = $this->verifierUtilisateur($request);

        if ($erreur) {
            return $erreur;
        }

        $notification = Notification::where(
            'destinataire_id',
            $request->user()->id
        )->find($id);

        if (!$notification) {
            return response()->json([
                'success' => false,
                'message' => 'Notification introuvable.'
            ], 404);
        }

        $notification->est_lue = true;
        $notification->save();

        return response()->json([
            'success' => true,
            'message' => 'Notification marquée comme lue.',
            'data' => $notification
        ], 200);
    }

    // Marquer toutes les notifications comme lues
    public function toutMarquerCommeLu(Request $request)
    {
        $erreur = $this->verifierUtilisateur($request);

        if ($erreur) {
            return $erreur;
        }

        Notification::where(
            'destinataire_id',
            $request->user()->id
        )
            ->where('est_lue', false)
            ->update([
                'est_lue' => true
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Toutes les notifications ont été marquées comme lues.'
        ], 200);
    }
}