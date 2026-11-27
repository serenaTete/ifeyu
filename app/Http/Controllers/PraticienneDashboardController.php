<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Creneau;
use App\Models\Praticienne;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PraticienneDashboardController extends Controller
{
    public function index()
    {
        $praticiennes = Praticienne::with([
            'categories',
            // On charge uniquement les créneaux occupés à venir pour le contrôle préventif (Option 2)
            'creneaux' => function ($query) {
                $query->with('prestation:id,libelle,categorie_id')
                    ->where('statut', 'occupe')
                    ->whereDate('jour', '>=', now()->toDateString());
            },
        ])->orderBy('nom')->get();

        $categories = Categorie::with('praticiennes:id,nom,prenom,statut')
            ->orderBy('libelle')
            ->get();

        return Inertia::render('Praticiennes/Index', [
            'praticiennes' => $praticiennes,
            'categories'   => $categories,
        ]);
    }

    // OPTION 1 : Création d'une praticienne avec ses catégories initiales
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nom'             => 'required|string|max:191',
            'prenom'          => 'required|string|max:191',
            'telephone'       => 'nullable|string|max:30',
            'role'            => 'required|string|max:100',
            'statut'          => 'required|in:actif,en_conge,inactif',
            'categorie_ids'   => 'required|array|min:1',
            'categorie_ids.*' => 'uuid|exists:categories,id',
        ], [
            'categorie_ids.required' => 'Veuillez sélectionner au moins une catégorie maîtrisée.',
            'categorie_ids.min'      => 'Veuillez sélectionner au moins une catégorie maîtrisée.',
        ]);

        $praticienne = Praticienne::create([
            'nom'       => $validated['nom'],
            'prenom'    => $validated['prenom'],
            'telephone' => $validated['telephone'] ?? null,
            'role'      => $validated['role'],
            'statut'    => $validated['statut'],
        ]);

        $praticienne->categories()->sync($validated['categorie_ids']);

        return redirect()->back()->with('success', 'Praticienne ajoutée et habilitations enregistrées.');
    }

    // OPTION 2 : Modification d'une praticienne et mise à jour de ses catégories
    public function update(Request $request, Praticienne $praticienne)
    {
        $validated = $request->validate([
            'nom'             => 'required|string|max:191',
            'prenom'          => 'required|string|max:191',
            'telephone'       => 'nullable|string|max:30',
            'role'            => 'required|string|max:100',
            'statut'          => 'required|in:actif,en_conge,inactif',
            'categorie_ids'   => 'required|array|min:1',
            'categorie_ids.*' => 'uuid|exists:categories,id',
        ], [
            'categorie_ids.required' => 'Une praticienne doit conserver au moins une catégorie.',
        ]);

        $praticienne->update([
            'nom'       => $validated['nom'],
            'prenom'    => $validated['prenom'],
            'telephone' => $validated['telephone'] ?? null,
            'role'      => $validated['role'],
            'statut'    => $validated['statut'],
        ]);

        $praticienne->categories()->sync($validated['categorie_ids']);

        return redirect()->back()->with('success', 'Profil et habilitations mis à jour.');
    }

    public function destroy(Praticienne $praticienne)
    {
        $rdvFuturs = Creneau::where('praticienne_id', $praticienne->id)
            ->where('statut', 'occupe')
            ->whereDate('jour', '>=', now()->toDateString())
            ->exists();

        if ($rdvFuturs) {
            return redirect()->back()->withErrors([
                'delete' => 'Impossible de supprimer cette praticienne : elle a des rendez-vous à venir.',
            ]);
        }

        $praticienne->delete();

        return redirect()->back()->with('success', 'Praticienne supprimée.');
    }

    // OPTION 3 : Affectation groupée depuis une catégorie de prestations
    public function syncCategoriePraticiennes(Request $request, Categorie $categorie)
    {
        $validated = $request->validate([
            'praticienne_ids'   => 'nullable|array',
            'praticienne_ids.*' => 'uuid|exists:praticiennes,id',
        ]);

        $categorie->praticiennes()->sync($validated['praticienne_ids'] ?? []);

        return redirect()->back()->with(
            'success',
            "Équipe habilitée mise à jour pour la catégorie « {$categorie->libelle} »."
        );
    }
}