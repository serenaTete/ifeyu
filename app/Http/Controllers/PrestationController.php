<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Prestation;
use App\Models\PrestationVariante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrestationController extends Controller
{
    public function index(): JsonResponse
    {
        $prestations = Prestation::with(['categorie', 'variantes', 'options.produit'])->get();
        return response()->json($prestations);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'categorie_id' => 'required|uuid|exists:categories,id',
            'libelle' => 'required|string|max:255',
            'prix' => 'required|numeric|min:0',
            'duree' => 'required|integer|min:5',
            'description' => 'nullable|string',
            'visuels' => 'nullable|array',
            'exiger_acompte' => 'boolean',
            'taux_acompte' => 'nullable|numeric|min:0|max:100',
            'statut' => 'in:actif,interne,brouillon',

            'variantes' => 'nullable|array',
            'variantes.*.nom' => 'required|string',
            'variantes.*.valeurs' => 'required|array',

            'options' => 'nullable|array',
            'options.*.nom' => 'required|string',
            'options.*.supp_prix' => 'integer|min:0',
            'options.*.supp_duree' => 'integer|min:0',
            'options.*.lier_stock' => 'boolean',
            'options.*.produit_id' => 'nullable|uuid|exists:produits,id',
            'options.*.quantite_stock' => 'nullable|integer|min:1',
        ]);

        $prestation = DB::transaction(function () use ($validated) {
            $prestation = Prestation::create($validated);

            if (!empty($validated['variantes'])) {
                foreach ($validated['variantes'] as $varianteData) {
                    $prestation->variantes()->create($varianteData);
                }
            }

            if (!empty($validated['options'])) {
                foreach ($validated['options'] as $optionData) {
                    $prestation->options()->create($optionData);
                }
            }

            return $prestation->load(['categorie', 'variantes', 'options.produit']);
        });

        return response()->json([
            'message' => 'Prestation paramétrée avec succès',
            'data' => $prestation,
        ], 201);
    }

    public function show(Prestation $prestation): JsonResponse
    {
        return response()->json($prestation->load(['categorie', 'variantes', 'options.produit']));
    }

   // Dans app/Http/Controllers/Api/PrestationController.php

public function update(Request $request, Prestation $prestation): JsonResponse
{
    $validated = $request->validate([
        'categorie_id' => 'sometimes|uuid|exists:categories,id',
        'libelle' => 'sometimes|string|max:255',
        'prix' => 'sometimes|numeric|min:0',
        'duree' => 'sometimes|integer|min:5',
        'description' => 'nullable|string',
        'visuels' => 'nullable|array',
        'exiger_acompte' => 'sometimes|boolean',
        'taux_acompte' => 'nullable|numeric|min:0|max:100',
        'statut' => 'sometimes|in:actif,interne,brouillon',

        // Mise à jour ou ajout groupé des variantes si envoyées
        'variantes' => 'sometimes|array',
        'variantes.*.id' => 'nullable|uuid|exists:prestation_variantes,id',
        'variantes.*.nom' => 'required_with:variantes|string',
        'variantes.*.valeurs' => 'required_with:variantes|array',
        'variantes.*.est_actif' => 'boolean',

        // Mise à jour ou ajout groupé des options si envoyées
        'options' => 'sometimes|array',
        'options.*.id' => 'nullable|uuid|exists:prestation_options,id',
        'options.*.nom' => 'required_with:options|string',
        'options.*.supp_prix' => 'integer|min:0',
        'options.*.supp_duree' => 'integer|min:0',
        'options.*.lier_stock' => 'boolean',
        'options.*.produit_id' => 'nullable|uuid|exists:produits,id',
        'options.*.quantite_stock' => 'nullable|integer|min:1',
        'options.*.est_actif' => 'boolean',
    ]);

    DB::transaction(function () use ($prestation, $validated) {
        $prestation->update($validated);

        // Synchronisation des variantes si présentes dans la requête
        if (array_key_exists('variantes', $validated)) {
            $idsConserves = [];
            foreach ($validated['variantes'] as $vData) {
                $variante = $prestation->variantes()->updateOrCreate(
                    ['id' => $vData['id'] ?? null],
                    $vData
                );
                $idsConserves[] = $variante->id;
            }
            $prestation->variantes()->whereNotIn('id', $idsConserves)->delete();
        }

        // Synchronisation des options si présentes dans la requête
        if (array_key_exists('options', $validated)) {
            $idsConserves = [];
            foreach ($validated['options'] as $oData) {
                $option = $prestation->options()->updateOrCreate(
                    ['id' => $oData['id'] ?? null],
                    $oData
                );
                $idsConserves[] = $option->id;
            }
            $prestation->options()->whereNotIn('id', $idsConserves)->delete();
        }
    });

    return response()->json([
        'message' => 'Prestation mise à jour et paramétrée avec succès',
        'data' => $prestation->fresh(['categorie', 'variantes', 'options.produit']),
    ]);
}

    public function destroy(Prestation $prestation): JsonResponse
    {
        $prestation->delete();
        return response()->json(['message' => 'Prestation supprimée']);
    }

    /**
     * Méthode du diagramme : activer() / désactiver une variante de prestation
     */
    public function toggleVariante(PrestationVariante $variante): JsonResponse
    {
        $variante->update(['est_actif' => !$variante->est_actif]);

        return response()->json([
            'message' => 'Statut de la variante mis à jour',
            'data' => $variante,
        ]);
    }

    /**
     * Calcul dynamique du prix, de la durée et vérification des stocks
     */
    public function simuler(Request $request, Prestation $prestation): JsonResponse
    {
        $data = $request->validate([
            'variante_valeur' => 'nullable|array',
            'option_ids' => 'nullable|array',
            'option_ids.*' => 'uuid|exists:prestation_options,id',
        ]);

        $optionIds = $data['option_ids'] ?? [];
        $variante = $data['variante_valeur'] ?? null;

        $options = $prestation->options()->whereIn('id', $optionIds)->get();
        foreach ($options as $option) {
            if (!$option->verifierStock()) {
                return response()->json([
                    'message' => "Stock insuffisant pour l'option : {$option->nom}",
                ], 422);
            }
        }

        return response()->json([
            'prestation' => $prestation->libelle,
            'prix_total' => $prestation->calculerPrix($variante, $optionIds),
            'duree_totale_minutes' => $prestation->calculerDuree($variante, $optionIds),
        ]);
    }


    // --- GESTION SÉPARÉE DES VARIANTES D'UNE PRESTATION ---

public function storeVariante(Request $request, Prestation $prestation): JsonResponse
{
    $validated = $request->validate([
        'nom' => 'required|string|max:255',
        'valeurs' => 'required|array|min:1',
        'est_actif' => 'boolean',
    ]);

    $variante = $prestation->variantes()->create($validated);

    return response()->json([
        'message' => 'Variante ajoutée à la prestation',
        'data' => $variante,
    ], 201);
}

public function updateVariante(Request $request, PrestationVariante $variante): JsonResponse
{
    $validated = $request->validate([
        'nom' => 'sometimes|string|max:255',
        'valeurs' => 'sometimes|array|min:1',
        'est_actif' => 'sometimes|boolean',
    ]);

    $variante->update($validated);

    return response()->json([
        'message' => 'Variante modifiée',
        'data' => $variante,
    ]);
}

public function destroyVariante(PrestationVariante $variante): JsonResponse
{
    $variante->delete();
    return response()->json(['message' => 'Variante supprimée']);
}

// --- GESTION SÉPARÉE DES OPTIONS D'UNE PRESTATION ---

public function storeOption(Request $request, Prestation $prestation): JsonResponse
{
    $validated = $request->validate([
        'nom' => 'required|string|max:255',
        'supp_prix' => 'integer|min:0',
        'supp_duree' => 'integer|min:0',
        'lier_stock' => 'boolean',
        'produit_id' => 'nullable|uuid|exists:produits,id',
        'quantite_stock' => 'nullable|integer|min:1',
        'est_actif' => 'boolean',
    ]);

    $option = $prestation->options()->create($validated);

    return response()->json([
        'message' => 'Option ajoutée à la prestation',
        'data' => $option->load('produit'),
    ], 201);
}

public function updateOption(Request $request, \App\Models\PrestationOption $option): JsonResponse
{
    $validated = $request->validate([
        'nom' => 'sometimes|string|max:255',
        'supp_prix' => 'sometimes|integer|min:0',
        'supp_duree' => 'sometimes|integer|min:0',
        'lier_stock' => 'sometimes|boolean',
        'produit_id' => 'nullable|uuid|exists:produits,id',
        'quantite_stock' => 'nullable|integer|min:1',
        'est_actif' => 'sometimes|boolean',
    ]);

    $option->update($validated);

    return response()->json([
        'message' => 'Option modifiée',
        'data' => $option->load('produit'),
    ]);
}

public function destroyOption(\App\Models\PrestationOption $option): JsonResponse
{
    $option->delete();
    return response()->json(['message' => 'Option supprimée']);
}




    
}