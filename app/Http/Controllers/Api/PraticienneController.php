<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Praticienne;
use Illuminate\Http\Request;

class PraticienneController extends Controller
{
    public function index()
    {
        return response()->json(Praticienne::with('categories')->get());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nom'           => 'required|string|max:191',
            'prenom'        => 'required|string|max:191',
            'telephone'     => 'nullable|string|max:30',
            'role'          => 'nullable|string|max:100',
            'statut'        => 'in:actif,en_conge,inactif',
            'categorie_ids' => 'required|array|min:1',
            'categorie_ids.*' => 'uuid|exists:categories,id',
        ]);

        $praticienne = Praticienne::create($validated);
        $praticienne->categories()->sync($validated['categorie_ids']);

        return response()->json($praticienne->load('categories'), 201);
    }

    public function update(Request $request, Praticienne $praticienne)
    {
        $validated = $request->validate([
            'nom'           => 'sometimes|string|max:191',
            'prenom'        => 'sometimes|string|max:191',
            'telephone'     => 'nullable|string|max:30',
            'role'          => 'nullable|string|max:100',
            'statut'        => 'in:actif,en_conge,inactif',
            'categorie_ids' => 'sometimes|array',
            'categorie_ids.*' => 'uuid|exists:categories,id',
        ]);

        $praticienne->update($validated);
        if (isset($validated['categorie_ids'])) {
            $praticienne->categories()->sync($validated['categorie_ids']);
        }

        return response()->json($praticienne->load('categories'));
    }

    public function destroy(Praticienne $praticienne)
    {
        $praticienne->delete();
        return response()->json(['message' => 'Praticienne supprimée.']);
    }

    public function verifierDisponibilite(Request $request, Praticienne $praticienne)
    {
        $request->validate([
            'jour'        => 'required|date',
            'heure_debut' => 'required|date_format:H:i',
            'duree'       => 'required|integer|min:1',
        ]);

        $disponible = $praticienne->verifierDisponibilite(
            $request->jour,
            $request->heure_debut,
            (int) $request->duree
        );

        return response()->json(['disponible' => $disponible]);
    }
}