<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Demande extends Model
{
    protected $appends = ['statut_effectif'];

    public function getStatutEffectifAttribute(): string
    {
        if ($this->statut_demande !== 'validee' || $this->type_demande !== 'mission') {
            return $this->statut_demande;
        }
        $mission = $this->mission;
        if ($mission?->type_transport !== 'Véhicule de service') {
            return $this->statut_demande;
        }

        return match ($mission->statut_affectation) {
            'affectee' => 'validee',
            'refusee' => 'refusee',
            default => 'validee',
        };
    }

    public function libelleType(): string
    {
        return $this->type_demande === 'conge'
            ? 'Congé'.($this->conge?->type_conge ? ' — '.$this->conge->type_conge : '')
            : 'Mission';
    }

    protected $fillable = [
        'agent_id',
        'type_demande',
        'statut_demande',
        'motif_refus',
        'pdf_path',
        'pdf_generated_at',
    ];

    protected function casts(): array
    {
        return [
            'pdf_generated_at' => 'datetime',
        ];
    }

    // Une demande appartient à un agent.
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    // Une demande peut contenir un congé.
    public function conge(): HasOne
    {
        return $this->hasOne(Conge::class);
    }

    // Une demande peut contenir une mission.
    public function mission(): HasOne
    {
        return $this->hasOne(Mission::class);
    }

    // Une demande peut avoir plusieurs pièces jointes.
    public function piecesJointes(): HasMany
    {
        return $this->hasMany(PieceJointe::class);
    }

    // Une demande peut avoir plusieurs notifications.
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    // Une demande peut avoir plusieurs étapes de validation.
    public function validations(): HasMany
    {
        return $this->hasMany(Validation::class);
    }
}