<?php

namespace App\Models\Produits;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CategorieProduit extends Model
{
    use HasUuids;

    protected $table = 'categorie_produits';

    protected $fillable = [
        'parent_id',
        'nom',
        'slug',
        'description',
        'image',
        'est_actif',
    ];

    protected $casts = [
        'est_actif' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (CategorieProduit $categorie) {
            if (empty($categorie->slug)) {
                $categorie->slug = Str::slug($categorie->nom) . '-' . Str::random(4);
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(CategorieProduit::class, 'parent_id');
    }

    public function enfants(): HasMany
    {
        return $this->hasMany(CategorieProduit::class, 'parent_id');
    }

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class, 'categorie_produit_id');
    }
}