<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class Prestation extends Model
{
    use HasUuids;

    protected $fillable = [
        'categorie_id',
        'libelle',
        'prix',
        'duree',
        'description',
        'visuels',
        'exiger_acompte',
        'taux_acompte',
        'statut',
    ];

    protected $casts = [
        'prix'           => 'float',
        'duree'          => 'integer',
        'visuels'        => 'array',
        'exiger_acompte' => 'boolean',
        'taux_acompte'   => 'float',
    ];

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(Categorie::class, 'categorie_id');
    }

    public function variantes(): HasMany
    {
        return $this->hasMany(PrestationVariante::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(PrestationOption::class);
    }

    public function calculerPrix(?array $variantesChoisies = null, array $optionIds = []): float
    {
        $total = (float) $this->prix;

        if (!empty($variantesChoisies)) {
            if (isset($variantesChoisies['supp_prix'])) {
                $total += (float) $variantesChoisies['supp_prix'];
            } else {
                foreach ($variantesChoisies as $variante) {
                    if (is_array($variante) && isset($variante['supp_prix'])) {
                        $total += (float) $variante['supp_prix'];
                    }
                }
            }
        }

        if (!empty($optionIds)) {
            $options = $this->options()->with('produit')->whereIn('id', $optionIds)->get();
            foreach ($options as $option) {
                $total += $option->calculerPrixTotal();
            }
        }

        return $total;
    }

    public function calculerDuree(?array $variantesChoisies = null, array $optionIds = []): int
    {
        $dureeTotale = (int) $this->duree;

        if (!empty($variantesChoisies)) {
            if (isset($variantesChoisies['supp_duree'])) {
                $dureeTotale += (int) $variantesChoisies['supp_duree'];
            } else {
                foreach ($variantesChoisies as $variante) {
                    if (is_array($variante) && isset($variante['supp_duree'])) {
                        $dureeTotale += (int) $variante['supp_duree'];
                    }
                }
            }
        }

        if (!empty($optionIds)) {
            $dureeTotale += (int) $this->options()
                ->whereIn('id', $optionIds)
                ->sum('supp_duree');
        }

        return $dureeTotale;
    }

    public function consommerStockOptions(array $optionIds): void
    {
        if (empty($optionIds)) {
            return;
        }

        $options = $this->options()
            ->with('produit')
            ->whereIn('id', $optionIds)
            ->get();

        foreach ($options as $option) {
            if (!$option->verifierStock()) {
                throw new RuntimeException(
                    "Stock insuffisant pour l'option « {$option->nom} »."
                );
            }
            $option->decrementer();
        }
    }
}