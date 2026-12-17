<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    protected $fillable = [
        'nom_service',
        'division_id',
    ];

    // Un service appartient à une division.
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    // Un service possède plusieurs agents.
    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }
}