<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categorie extends Model
{
    use HasUuids;

    protected $fillable = ['libelle'];

    public function prestations(): HasMany
    {
        return $this->hasMany(Prestation::class);
    }

    public function praticiennes()
{
    return $this->belongsToMany(Praticienne::class, 'categorie_praticienne');
}
}