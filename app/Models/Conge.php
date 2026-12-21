<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Conge extends Model
{
    protected $fillable = [
        'demande_id',
        'type_conge',
        'date_debut',
        'date_fin',
        'nbr_de_jours',
        'adresse_residence',
        'telephone',
        'motif',
        'remplacant_id',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date:Y-m-d',
            'date_fin' => 'date:Y-m-d',
            'nbr_de_jours' => 'decimal:2',
        ];
    }

    // Le congé appartient à une demande.
    public function demande(): BelongsTo
    {
        return $this->belongsTo(Demande::class);
    }

    // L'agent qui remplace le demandeur.
    public function remplacant(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'remplacant_id');
    }
}
