<?php

namespace App\Models\Produits;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Produit extends Model
{
    use HasUuids;

    protected $fillable = [
    'categorie_produit_id',
    'variant_id',
    'variant_valeur', // <-- Ajouté
    'nom',
    'sku',
    'description',
    'prix_achat',
    'prix_vente',
    'prix_promo',
    'type_usage',
    'stock',
    'seuil_alerte',
    'visuels',
    'statut',
];

    protected $casts = [
        'prix_achat' => 'float',
        'prix_vente' => 'float',
        'prix_promo' => 'float',
        'stock' => 'integer',
        'seuil_alerte' => 'integer',
        'visuels' => 'array',
    ];

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieProduit::class, 'categorie_produit_id');
    }

    /**
     * Le produit appartient à / est relié à une variante (variant_id)
     */
    public function variante(): BelongsTo
    {
        return $this->belongsTo(ProduitVariante::class, 'variant_id');
    }


    // Dans app/Models/Produits/Produit.php

public function calculerPrix(?string $valeurLibelle = null): float
{
    if ($valeurLibelle && $this->variante) {
        foreach ($this->variante->valeurs as $item) {
            if (($item['libelle'] ?? null) === $valeurLibelle && isset($item['prix_vente']) && $item['prix_vente'] !== '') {
                return (float) $item['prix_vente'];
            }
        }
    }

    return (float) ($this->prix_promo ?? $this->prix_vente);
}
}