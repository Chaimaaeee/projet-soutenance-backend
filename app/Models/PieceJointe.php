<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PieceJointe extends Model
{
    protected $table = 'pieces_jointes';
    protected $fillable = [
        'demande_id',
        'nom_fichier',
        'chemin_fichier',
        'type_mime',
        'taille_octets',
    ];

    protected function casts(): array
    {
        return [
            'taille_octets' => 'integer',
        ];
    }

    // La pièce jointe appartient à une demande.
    public function demande(): BelongsTo
    {
        return $this->belongsTo(Demande::class);
    }
}