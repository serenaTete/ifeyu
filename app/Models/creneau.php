<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Creneau extends Model
{
    use HasUuids;

    protected $table = 'creneaux';

    protected $fillable = [
        'praticienne_id', 'prestation_id', 'client_id',
        'jour', 'heure_debut', 'duree', 'statut',
        'variantes_choisies', 'options_choisies',
    ];

    protected $casts = [
        'variantes_choisies' => 'array',
        'options_choisies'   => 'array',
    ];

    public function praticienne() { return $this->belongsTo(Praticienne::class); }
    public function prestation()  { return $this->belongsTo(Prestation::class); }
    public function client()      { return $this->belongsTo(Client::class); }
}