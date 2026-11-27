<?php

namespace App\Models;

use App\Models\Produits\Produit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrestationOption extends Model
{
    use HasUuids;

    protected $fillable = [
        'prestation_id',
        'nom',
        'supp_prix',
        'supp_duree',
        'lier_stock',
        'produit_id',
        'quantite_stock',
        'est_actif',
    ];

    protected $casts = [
        'supp_prix' => 'integer',
        'supp_duree' => 'integer',
        'lier_stock' => 'boolean',
        'quantite_stock' => 'integer',
        'est_actif' => 'boolean',
    ];

    public function prestation(): BelongsTo
    {
        return $this->belongsTo(Prestation::class);
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }

    public function verifierStock(): bool
    {
        if (!$this->lier_stock || !$this->produit) {
            return true;
        }

        return $this->produit->stock >= ($this->quantite_stock ?? 1);
    }

    public function decrementer(): void
    {
        if ($this->lier_stock && $this->produit && $this->quantite_stock > 0) {
            $this->produit->decrement('stock', $this->quantite_stock);

            if ($this->produit->fresh()->stock <= 0) {
                $this->produit->update(['statut' => 'rupture']);
            }
        }
    }

    /**
     * Méthode du diagramme : calculerMarge()
     */
    public function calculerMarge(): float
    {
        if (!$this->lier_stock || !$this->produit) {
            return (float) $this->supp_prix;
        }

        $coutProduit = $this->produit->prix_achat * ($this->quantite_stock ?? 1);
        return (float) ($this->supp_prix - $coutProduit);
    }


    // Dans app/Models/PrestationOption.php

public function calculerPrixTotal(): float
{
    $coutProduit = 0;

    if ($this->lier_stock && $this->produit) {$coutProduit = (float) $this->produit->prix_vente * (int) ($this->quantite_stock ?? 1);
    }

    return $coutProduit + (float) ($this->supp_prix ?? 0);
}
}