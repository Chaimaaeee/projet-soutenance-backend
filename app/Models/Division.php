<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Division extends Model
{
    protected $fillable = [
        'nom_division',
    ];

    // Une division possède plusieurs services.
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    // Une division possède plusieurs agents.
    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }
}