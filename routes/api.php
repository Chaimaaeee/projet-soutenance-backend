<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DemandeController;
use App\Http\Controllers\Api\DivisionController;
use App\Http\Controllers\Api\MissionController;
use App\Http\Controllers\Api\MobileController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SoldeController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\ValidationController;
use Illuminate\Support\Facades\Route;

// ========================================
// AUTHENTIFICATION
// ========================================

Route::post('/login', [AuthController::class, 'login']);

// ========================================
// ROUTES PROTÉGÉES PAR SANCTUM
// ========================================

Route::middleware('auth:sanctum')->group(function () {

    // ========================================
    // AUTHENTIFICATION
    // ========================================

    Route::get('/admin/demandes', [MobileController::class, 'demandes']);
    Route::get('/smc/parc', [MobileController::class, 'parc']);
    Route::post('/smc/parc', [MobileController::class, 'vehicle']);
    Route::match(['put', 'delete'], '/smc/parc/{id}', [MobileController::class, 'vehicle'])->whereNumber('id');
    Route::get('/smc/suivi', [MobileController::class, 'missions']);
    Route::post('/smc/decision', [MobileController::class, 'decision']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::put('/me/contact', [AuthController::class, 'contact']);
    Route::get('/me', [AuthController::class, 'me']);

    // ========================================
    // GESTION DES UTILISATEURS
    // ========================================

    Route::get('/users', [UserController::class, 'index']);

    Route::get('/users/responsables', [
        UserController::class,
        'responsables',
    ]);

    Route::post('/users', [UserController::class, 'store']);

    Route::put('/users/{agent}', [
        UserController::class,
        'update',
    ]);

    Route::delete('/users/{agent}', [
        UserController::class,
        'destroy',
    ]);

    // ========================================
    // GESTION DES DIVISIONS
    // ========================================

    Route::get('/divisions', [DivisionController::class, 'index']);
    Route::post('/divisions', [DivisionController::class, 'store']);

    Route::put('/divisions/{division}', [
        DivisionController::class,
        'update',
    ]);

    Route::delete('/divisions/{division}', [
        DivisionController::class,
        'destroy',
    ]);

    // ========================================
    // GESTION DES SERVICES
    // ========================================

    Route::get('/services', [ServiceController::class, 'index']);
    Route::post('/services', [ServiceController::class, 'store']);

    Route::put('/services/{service}', [
        ServiceController::class,
        'update',
    ]);

    Route::delete('/services/{service}', [
        ServiceController::class,
        'destroy',
    ]);

    // ========================================
    // GESTION DES SOLDES DE CONGÉS
    // ========================================

    Route::get('/soldes/{agentId}', [
        SoldeController::class,
        'show',
    ]);

    // ========================================
    // GESTION DES DEMANDES PERSONNELLES
    // ========================================

    Route::get('/demandes/{id}/pdf', [DemandeController::class, 'pdf'])->whereNumber('id');
    Route::get('/demandes', [
        DemandeController::class,
        'index',
    ]);

    Route::get('/demandes/remplacants', [DemandeController::class, 'remplacants']);
    Route::get('/demandes/{id}', [
        DemandeController::class,
        'show',
    ]);

    // ========================================
    // CRÉATION DES DEMANDES
    // ========================================

    Route::post('/demandes/conge', [
        DemandeController::class,
        'storeConge',
    ]);

    Route::post('/demandes/mission', [
        DemandeController::class,
        'storeMission',
    ]);

    // ========================================
    // VALIDATION HIÉRARCHIQUE
    // ========================================

    // Afficher les demandes en attente du responsable
    Route::get('/validations/demandes', [
        ValidationController::class,
        'index',
    ]);

    // Accepter une demande
    Route::post('/validations/{id}/accepter', [
        ValidationController::class,
        'accepter',
    ]);

    // Refuser une demande
    Route::post('/validations/{id}/refuser', [
        ValidationController::class,
        'refuser',
    ]);

    // ========================================
    // GESTION DES MISSIONS - SMC
    // ========================================

    // Afficher les missions validées nécessitant un véhicule
    Route::get('/smc/missions', [
        MissionController::class,
        'index',
    ]);

    // Afficher les véhicules disponibles
    Route::get('/smc/vehicules', [
        MissionController::class,
        'vehiculesDisponibles',
    ]);

    // Affecter un véhicule à une mission
    Route::post('/smc/missions/{id}/affecter-vehicule', [
        MissionController::class,
        'affecterVehicule',
    ]);

    // ========================================
    // GESTION DES NOTIFICATIONS
    // ========================================

    // Afficher toutes les notifications
    Route::get('/notifications', [
        NotificationController::class,
        'index',
    ]);

    // Afficher les notifications non lues
    Route::get('/notifications/non-lues', [
        NotificationController::class,
        'nonLues',
    ]);

    // Marquer une notification comme lue
    Route::put('/notifications/{id}/lue', [
        NotificationController::class,
        'marquerCommeLue',
    ]);

    // Marquer toutes les notifications comme lues
    Route::put('/notifications/tout-lu', [
        NotificationController::class,
        'toutMarquerCommeLu',
    ]);

});
