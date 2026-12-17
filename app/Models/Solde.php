<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Solde extends Model
{
    protected $fillable = [
        'agent_id',
        'solde_annuel',
        'solde_disponible',
        'annee_renouvellement',
    ];

    protected function casts(): array
    {
        return [
            'solde_annuel' => 'decimal:2',
            'solde_disponible' => 'decimal:2',
            'annee_renouvellement' => 'integer',
        ];
    }

    // Un solde appartient à un seul agent.
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}