<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use HasUuids;

    protected $fillable = [
        'prenom',
        'nom',
        'telephone',
        'email',
    ];

    public function creneaux(): HasMany
    {
        return $this->hasMany(Creneau::class);
    }

    public function factures(): HasMany
    {
        return $this->hasMany(Facture::class);
    }

    public function creances(): HasMany
    {
        return $this->hasMany(Creance::class)->where('reglee', false);
    }
}