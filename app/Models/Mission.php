<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Mission extends Model
{
    protected $fillable = [
        'demande_id',
        'objet_mission',
        'ville_depart',
        'ville_destination',
        'date_aller',
        'date_retour',
        'observations',
        'type_transport',
        'statut_affectation',
        'vehicule_id',
    ];

    protected function casts(): array
    {
        return [
            'date_aller' => 'date:Y-m-d',
            'date_retour' => 'date:Y-m-d',
        ];
    }

    // La mission appartient à une demande.
    public function demande(): BelongsTo
    {
        return $this->belongsTo(Demande::class);
    }

    // La mission peut être associée à un véhicule.
    public function vehicule(): BelongsTo
    {
        return $this->belongsTo(Vehicule::class);
    }
}
