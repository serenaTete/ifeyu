<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Categorie;
use Illuminate\Http\Request;

class CategorieController extends Controller
{
    // Récupérer toutes les catégories (utile pour l'IHM)
    public function index()
    {
        return response()->json(Categorie::all(), 200);
    }

    // Correspond à creer()
    public function store(Request $request)
    {
        $validated = $request->validate([
            'libelle' => 'required|string|max:255|unique:categories,libelle',
        ]);

        $categorie = Categorie::create($validated);

        return response()->json([
            'message' => 'Catégorie créée avec succès',
            'data' => $categorie
        ], 201);
    }

    // Correspond à modifier()
    public function update(Request $request, Categorie $categorie)
    {
        $validated = $request->validate([
            'libelle' => 'required|string|max:255|unique:categories,libelle,' . $categorie->id,
        ]);

        $categorie->update($validated);

        return response()->json([
            'message' => 'Catégorie modifiée avec succès',
            'data' => $categorie
        ], 200);
    }

    // Correspond à supprimer()
    public function destroy(Categorie $categorie)
    {
        $categorie->delete();

        return response()->json([
            'message' => 'Catégorie supprimée avec succès'
        ], 200);
    }
}