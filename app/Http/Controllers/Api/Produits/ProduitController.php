<?php

namespace App\Http\Controllers\Api\Produits;

use App\Http\Controllers\Controller;
use App\Models\Produits\Produit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProduitController extends Controller
{
    public function index(): JsonResponse
    {
        $produits = Produit::with(['categorie', 'variante'])->get();
        return response()->json($produits);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'categorie_produit_id' => 'nullable|uuid|exists:categorie_produits,id',
            'variant_id' => 'nullable|uuid|exists:produit_variantes,id',
            'nom' => 'required|string|max:255',
            'sku' => 'nullable|string|unique:produits,sku',
            'description' => 'nullable|string',
            'prix_achat' => 'numeric|min:0',
            'prix_vente' => 'required|numeric|min:0',
            'prix_promo' => 'nullable|numeric|min:0',
            'type_usage' => 'in:vente,cabine,mixte',
            'stock' => 'integer|min:0',
            'seuil_alerte' => 'integer|min:0',
            'visuels' => 'nullable|array',
            'statut' => 'in:en_stock,rupture,masque',
        ]);

        $produit = Produit::create($validated);

        return response()->json([
            'message' => 'Produit créé avec succès',
            'data' => $produit->load(['categorie', 'variante']),
        ], 201);
    }

    public function show(Produit $produit): JsonResponse
    {
        return response()->json($produit->load(['categorie', 'variante']));
    }

    public function update(Request $request, Produit $produit): JsonResponse
    {
        $validated = $request->validate([
            'categorie_produit_id' => 'nullable|uuid|exists:categorie_produits,id',
            'variant_id' => 'nullable|uuid|exists:produit_variantes,id',
            'nom' => 'sometimes|string|max:255',
            'sku' => 'nullable|string|unique:produits,sku,' . $produit->id,
            'description' => 'nullable|string',
            'prix_achat' => 'sometimes|numeric|min:0',
            'prix_vente' => 'sometimes|numeric|min:0',
            'prix_promo' => 'nullable|numeric|min:0',
            'type_usage' => 'sometimes|in:vente,cabine,mixte',
            'stock' => 'sometimes|integer|min:0',
            'seuil_alerte' => 'sometimes|integer|min:0',
            'visuels' => 'nullable|array',
            'statut' => 'sometimes|in:en_stock,rupture,masque',
        ]);

        $produit->update($validated);

        return response()->json([
            'message' => 'Produit mis à jour',
            'data' => $produit->load(['categorie', 'variante']),
        ]);
    }

    public function destroy(Produit $produit): JsonResponse
    {
        $produit->delete();
        return response()->json(['message' => 'Produit supprimé']);
    }
}