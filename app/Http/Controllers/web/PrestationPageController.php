<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Categorie;
use App\Models\Prestation;
use App\Models\Produits\CategorieProduit;
use App\Models\Produits\Produit;
use App\Models\Produits\ProduitVariante;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PrestationPageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Prestations/Index', [
            'prestations' => Prestation::with(['categorie', 'variantes', 'options.produit'])->latest()->get(),
            'categories' => Categorie::all(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Prestations/Parametrage', [
            'prestation' => null,
            'categories' => Categorie::all(),
            'produits' => Produit::where('statut', 'en_stock')->get(['id', 'nom', 'stock']),
        ]);
    }

    public function edit(Prestation $prestation): Response
    {
        return Inertia::render('Prestations/Parametrage', [
            'prestation' => $prestation->load(['variantes', 'options']),
            'categories' => Categorie::all(),
            'produits' => Produit::where('statut', 'en_stock')->get(['id', 'nom', 'stock']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validerPrestation($request);

        DB::transaction(function () use ($validated) {
            $prestation = Prestation::create($validated);

            foreach ($validated['variantes'] ?? [] as $vData) {
                $prestation->variantes()->create($vData);
            }

            foreach ($validated['options'] ?? [] as $oData) {
                $prestation->options()->create($oData);
            }
        });

        return redirect()->route('prestations.index')->with('success', 'Prestation paramétrée avec succès.');
    }

    public function update(Request $request, Prestation $prestation): RedirectResponse
    {
        $validated = $this->validerPrestation($request);

        DB::transaction(function () use ($prestation, $validated) {
            $prestation->update($validated);

            // Synchronisation des variantes
            $vIds = [];
            foreach ($validated['variantes'] ?? [] as $vData) {
                $v = $prestation->variantes()->updateOrCreate(['id' => $vData['id'] ?? null], $vData);
                $vIds[] = $v->id;
            }
            $prestation->variantes()->whereNotIn('id', $vIds)->delete();

            // Synchronisation des options
            $oIds = [];
            foreach ($validated['options'] ?? [] as $oData) {
                $o = $prestation->options()->updateOrCreate(['id' => $oData['id'] ?? null], $oData);
                $oIds[] = $o->id;
            }
            $prestation->options()->whereNotIn('id', $oIds)->delete();
        });

        return redirect()->route('prestations.index')->with('success', 'Paramétrage de la prestation mis à jour.');
    }

    public function destroy(Prestation $prestation): RedirectResponse
    {
        $prestation->delete();
        return back()->with('success', 'Prestation supprimée.');
    }

    private function validerPrestation(Request $request): array
    {
        return $request->validate([
            'categorie_id' => 'required|uuid|exists:categories,id',
            'libelle' => 'required|string|max:255',
            'prix' => 'required|numeric|min:0',
            'duree' => 'required|integer|min:5',
            'description' => 'nullable|string',
            'statut' => 'in:actif,interne,brouillon',
            'variantes' => 'nullable|array',
            'variantes.*.id' => 'nullable|uuid',
            'variantes.*.nom' => 'required|string',
            'variantes.*.valeurs' => 'required|array|min:1',
            'variantes.*.est_actif' => 'boolean',
            'options' => 'nullable|array',
            'options.*.id' => 'nullable|uuid',
            'options.*.nom' => 'required|string',
            'options.*.supp_prix' => 'integer|min:0',
            'options.*.supp_duree' => 'integer|min:0',
            'options.*.lier_stock' => 'boolean',
            'options.*.produit_id' => 'nullable|uuid|exists:produits,id',
            'options.*.quantite_stock' => 'nullable|integer|min:1',
        ]);
    }
}