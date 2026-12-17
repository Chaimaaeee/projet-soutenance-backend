<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Validation extends Model
{
    protected $fillable = [
        'demande_id',
        'responsable_id',
        'decision',
        'commentaire',
        'date_decision',
    ];

    protected function casts(): array
    {
        return [
            'date_decision' => 'datetime',
        ];
    }

    // La validation appartient à une demande.
    public function demande(): BelongsTo
    {
        return $this->belongsTo(Demande::class);
    }

    // La validation est effectuée par un compte utilisateur.
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }
}