<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    protected $fillable = [
        'destinataire_id',
        'demande_id',
        'message',
        'type',
        'date_envoi',
        'est_lue',
    ];

    protected function casts(): array
    {
        return [
            'date_envoi' => 'datetime',
            'est_lue' => 'boolean',
        ];
    }

    // La notification appartient à un utilisateur.
    public function destinataire(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destinataire_id');
    }

    // La notification peut être liée à une demande.
    public function demande(): BelongsTo
    {
        return $this->belongsTo(Demande::class);
    }
}