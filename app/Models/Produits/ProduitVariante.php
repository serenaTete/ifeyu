<?php

namespace App\Models\Produits;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProduitVariante extends Model
{
    use HasUuids;

    protected $fillable = [
        'nom',
        'valeurs',
        'est_actif',
    ];

    protected $casts = [
        'valeurs' => 'array',
        'est_actif' => 'boolean',
    ];

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class, 'variant_id');
    }
}