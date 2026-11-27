<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Creneau;
use App\Models\Facture;
use App\Models\Praticienne;
use App\Models\Prestation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AffectationPrestationController extends Controller
{
    // Étape 1 du diagramme de séquences : Filtrage des praticiennes habilitées[cite: 1]
    public function rechercherPraticiennes(Request $request)
    {
        $validated = $request->validate([
            'prestation_id' => 'required|uuid|exists:prestations,id',
            'jour'          => 'nullable|date',
            'heure_debut'   => 'nullable|date_format:H:i',
            'duree_totale'  => 'nullable|integer|min:1',
        ]);

        $prestation = Prestation::findOrFail($validated['prestation_id']);

        $praticiennes = Praticienne::where('statut', 'actif')
            ->whereHas('categories', fn ($q) => $q->where('categories.id', $prestation->categorie_id))
            ->get()
            ->map(function ($p) use ($validated, $prestation) {
                $duree = $validated['duree_totale'] ?? $prestation->duree;
                $libre = (!empty($validated['jour']) && !empty($validated['heure_debut']))
                    ? $p->verifierDisponibilite($validated['jour'], $validated['heure_debut'], (int) $duree)
                    : true;

                return [
                    'id'         => $p->id,
                    'nom'        => $p->nom,
                    'prenom'     => $p->prenom,
                    'role'       => $p->role,
                    'disponible' => $libre,
                ];
            });

        return response()->json([
            'prestation'   => $prestation,
            'praticiennes' => $praticiennes,
        ]);
    }

    // Étape 2 du diagramme de séquences : Confirmation créneau & Bloc alt (Libre & Habilitée vs Occupée / Non habilitée)[cite: 1]
    public function confirmerAffectation(Request $request)
    {
        $validated = $request->validate([
            'client_id'          => 'required|uuid|exists:clients,id',
            'praticienne_id'     => 'required|uuid|exists:praticiennes,id',
            'prestation_id'      => 'required|uuid|exists:prestations,id',
            'jour'               => 'required|date',
            'heure_debut'        => 'required|date_format:H:i',
            'variantes_choisies' => 'nullable|array',
            'option_ids'         => 'nullable|array',
            'option_ids.*'       => 'uuid|exists:prestation_options,id',
            'generer_facture'    => 'boolean',
        ]);

        $prestation  = Prestation::with('options.produit')->findOrFail($validated['prestation_id']);
        $praticienne = Praticienne::findOrFail($validated['praticienne_id']);

        // Calcul dynamique prix & durée
        $prixFinal  = $prestation->calculerPrix($validated['variantes_choisies'] ?? [], $validated['option_ids'] ?? []);
        $dureeTotal = $prestation->calculerDuree($validated['variantes_choisies'] ?? [], $validated['option_ids'] ?? []);

        // Branche ELSE 1 : Praticienne non habilitée[cite: 1]
        if (!$praticienne->estHabilitee($prestation->categorie_id)) {
            return response()->json([
                'statut'  => 'rejete',
                'motif'   => 'non_habilitee',
                'message' => 'Praticienne non habilitée pour cette catégorie de prestation.',
            ], 422);
        }

        // Branche ELSE 2 : Créneau occupé[cite: 1]
        if (!$praticienne->verifierDisponibilite($validated['jour'], $validated['heure_debut'], $dureeTotal)) {
            return response()->json([
                'statut'  => 'rejete',
                'motif'   => 'creneau_occupe',
                'message' => 'Créneau occupé pour cette praticienne sur cette plage horaire.',
            ], 409);
        }

        // Branche ALT : Libre et habilitée -> Enregistrement du rendez-vous / créneau + stock + facture[cite: 1, 3, 4]
        return DB::transaction(function () use ($validated, $prestation, $praticienne, $prixFinal, $dureeTotal) {
            $optionsChoisies = $prestation->options()
                ->whereIn('id', $validated['option_ids'] ?? [])
                ->get()
                ->toArray();

            $creneau = Creneau::create([
                'praticienne_id'     => $praticienne->id,
                'prestation_id'      => $prestation->id,
                'client_id'          => $validated['client_id'],
                'jour'               => $validated['jour'],
                'heure_debut'        => $validated['heure_debut'],
                'duree'              => $dureeTotal,
                'statut'             => 'occupe',
                'variantes_choisies' => $validated['variantes_choisies'] ?? [],
                'options_choisies'   => $optionsChoisies,
            ]);

            // Consommation du stock des produits liés aux options[cite: 4]
            $prestation->consommerStockOptions($validated['option_ids'] ?? []);

            // Génération automatique de la facture associée si demandée[cite: 3]
            $facture = null;
            if ($validated['generer_facture'] ?? true) {
                $facture = Facture::create([
                    'numero'        => 'FAC-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4)),
                    'client_id'     => $validated['client_id'],
                    'date'          => now()->toDateString(),
                    'prestations'   => [[
                        'prestation_id'  => $prestation->id,
                        'libelle'        => $prestation->libelle,
                        'praticienne'    => $praticienne->prenom . ' ' . $praticienne->nom,
                        'variantes'      => $validated['variantes_choisies'] ?? [],
                        'options'        => $optionsChoisies,
                        'duree'          => $dureeTotal,
                        'prix_final'     => $prixFinal,
                    ]],
                    'produits'      => [],
                    'sous_total'    => $prixFinal,
                    'remise'        => 0,
                    'montant_total' => $prixFinal,
                    'montant_paye'  => 0,
                    'reste_a_payer' => $prixFinal,
                    'statut'        => 'impayee',
                ]);
            }

            return response()->json([
                'statut'  => 'confirme',
                'message' => 'Prestation affectée et créneau enregistré.',
                'creneau' => $creneau->load(['praticienne', 'prestation', 'client']),
                'facture' => $facture,
            ], 201);
        });
    }
}