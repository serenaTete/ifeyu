<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Creneau;
use App\Models\Praticienne;
use Illuminate\Http\Request;

class CreneauController extends Controller
{
    // Lister les créneaux (filtrable par jour ou praticienne)
    public function index(Request $request)
    {
        $query = Creneau::with(['praticienne', 'prestation', 'client']);

        if ($request->filled('jour')) {
            $query->whereDate('jour', $request->jour);
        }
        if ($request->filled('praticienne_id')) {
            $query->where('praticienne_id', $request->praticienne_id);
        }

        return response()->json($query->orderBy('jour')->orderBy('heure_debut')->get());
    }

    // Ajouter() un créneau (libre ou bloqué manuellement)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'praticienne_id' => 'required|uuid|exists:praticiennes,id',
            'prestation_id'  => 'nullable|uuid|exists:prestations,id',
            'client_id'      => 'nullable|uuid|exists:clients,id',
            'jour'           => 'required|date',
            'heure_debut'    => 'required|date_format:H:i',
            'duree'          => 'required|integer|min:1',
            'statut'         => 'in:libre,occupe',
        ]);

        $praticienne = Praticienne::findOrFail($validated['praticienne_id']);

        if (($validated['statut'] ?? 'occupe') === 'occupe'
            && !$praticienne->verifierDisponibilite($validated['jour'], $validated['heure_debut'], (int) $validated['duree'])
        ) {
            return response()->json([
                'message' => 'Ce créneau chevauche un créneau déjà occupé pour cette praticienne.',
            ], 409);
        }

        $creneau = Creneau::create($validated);

        return response()->json($creneau->load(['praticienne', 'prestation', 'client']), 201);
    }

    public function show(Creneau $creneau)
    {
        return response()->json($creneau->load(['praticienne', 'prestation', 'client']));
    }

    // Modifier() un créneau (déplacer l'horaire, changer de praticienne ou libérer le statut)
    public function update(Request $request, Creneau $creneau)
    {
        $validated = $request->validate([
            'praticienne_id' => 'sometimes|uuid|exists:praticiennes,id',
            'jour'           => 'sometimes|date',
            'heure_debut'    => 'sometimes|date_format:H:i',
            'duree'          => 'sometimes|integer|min:1',
            'statut'         => 'sometimes|in:libre,occupe',
        ]);

        $creneau->update($validated);

        return response()->json($creneau->fresh(['praticienne', 'prestation', 'client']));
    }

    // Supprimer() un créneau
    public function destroy(Creneau $creneau)
    {
        $creneau->delete();

        return response()->json(['message' => 'Créneau supprimé.']);
    }
}