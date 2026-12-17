<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicule extends Model
{
    protected $fillable = [
        'matricule',
        'marque',
        'modele',
        'statut',
    ];

    // Un véhicule peut être affecté à plusieurs missions.
    public function missions(): HasMany
    {
        return $this->hasMany(Mission::class);
    }
}