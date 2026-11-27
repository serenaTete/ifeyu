<?php

namespace App\Http\Controllers\Api\Produits;

use App\Http\Controllers\Controller;
use App\Models\Produits\ProduitVariante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProduitVarianteController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(ProduitVariante::all());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'valeurs' => 'required|array|min:1',
            'est_actif' => 'boolean',
        ]);

        $variante = ProduitVariante::create($validated);

        return response()->json([
            'message' => 'Variante produit créée avec succès',
            'data' => $variante,
        ], 201);
    }

    public function update(Request $request, ProduitVariante $produitVariante): JsonResponse
    {
        $validated = $request->validate([
            'nom' => 'sometimes|string|max:255',
            'valeurs' => 'sometimes|array|min:1',
            'est_actif' => 'sometimes|boolean',
        ]);

        $produitVariante->update($validated);

        return response()->json([
            'message' => 'Variante produit mise à jour',
            'data' => $produitVariante,
        ]);
    }

    public function destroy(ProduitVariante $produitVariante): JsonResponse
    {
        $produitVariante->delete();
        return response()->json(['message' => 'Variante produit supprimée']);
    }
}