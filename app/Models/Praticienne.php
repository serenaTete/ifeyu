<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Praticienne extends Model
{
    use HasUuids;

    protected $fillable = ['nom', 'prenom', 'telephone', 'role', 'statut'];

    public function categories()
    {
        return $this->belongsToMany(Categorie::class, 'categorie_praticienne');
    }

    public function creneaux()
    {
        return $this->hasMany(Creneau::class);
    }

    // Méthode issue du diagramme : estHabilitee(categorie_id)[cite: 1, 4]
    public function estHabilitee(string $categorieId): bool
    {
        return $this->statut === 'actif'
            && $this->categories()->where('categories.id', $categorieId)->exists();
    }

    // Méthode issue du diagramme : verifierDisponibilite(jour, heureDebut, dureeMin)[cite: 1, 4]
    public function verifierDisponibilite(string $jour, string $heureDebut, int $dureeMin): bool
    {
        if ($this->statut !== 'actif') {
            return false;
        }

        $debutDemande = Carbon::parse("$jour $heureDebut");
        $finDemande   = $debutDemande->copy()->addMinutes($dureeMin);

        $creneauxOccupes = $this->creneaux()
            ->where('jour', $jour)
            ->where('statut', 'occupe')
            ->get();

        foreach ($creneauxOccupes as $c) {
            $debutExistant = Carbon::parse("{$c->jour} {$c->heure_debut}");
            $finExistant   = $debutExistant->copy()->addMinutes($c->duree);

            // Chevauchement horaire
            if ($debutDemande->lt($finExistant) && $finDemande->gt($debutExistant)) {
                return false;
            }
        }

        return true;
    }
}