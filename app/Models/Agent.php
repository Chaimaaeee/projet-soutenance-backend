<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Agent extends Model
{
    protected $fillable = [
        'matricule',
        'nom',
        'prenom',
        'telephone', 'adresse', 'direction',
        'situation',
        'service_id',
        'division_id',
        'responsable_id',
    ];

    // Un agent appartient à un service.
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    // Un agent appartient à une division.
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    // Un agent possède éventuellement un responsable.
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'responsable_id');
    }

    // Un responsable peut avoir plusieurs agents.
    public function subordonnes(): HasMany
    {
        return $this->hasMany(Agent::class, 'responsable_id');
    }

    // Un agent peut avoir plusieurs comptes.
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    // Un agent possède un seul solde de congés.
    public function solde(): HasOne
    {
        return $this->hasOne(Solde::class);
    }

    // Un agent peut envoyer plusieurs demandes.
    public function demandes(): HasMany
    {
        return $this->hasMany(Demande::class);
    }
}
