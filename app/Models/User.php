<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory;

    protected $fillable = [
        'agent_id',
        'email',
        'password',
        'type_compte',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    // Un compte appartient à un agent.
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    // Les validations effectuées par ce responsable.
    public function validationsEffectuees(): HasMany
    {
        return $this->hasMany(Validation::class, 'responsable_id');
    }
}