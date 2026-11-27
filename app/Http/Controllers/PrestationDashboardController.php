<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Prestation;
use App\Models\PrestationOption;
use App\Models\PrestationVariante;
use App\Models\Produits\CategorieProduit;
use App\Models\Produits\Produit;
use App\Models\Produits\ProduitVariante;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PrestationDashboardController extends Controller
{
    public function index()
    {
        return Inertia::render('Prestations/Index', [
            'categories'        => Categorie::withCount('prestations')->latest()->get(),
            'prestations'       => Prestation::with(['categorie', 'variantes', 'options.produit'])->latest()->get(),
            'produits'          => Produit::with(['categorie', 'variante'])->latest()->get(),
            'categorieProduits' => CategorieProduit::with('enfants')->latest()->get(),
            'produitVariantes'  => ProduitVariante::latest()->get(),
        ]);
    }

    // =========================================================================
    // 1. ACTIONS CATÉGORIES DE PRESTATIONS (Existant)
    // =========================================================================

    public function storeCategorie(Request $request)
    {
        $validated = $request->validate([
            'libelle' => 'required|string|max:191|unique:categories,libelle',
        ]);

        Categorie::create($validated);

        return redirect()->back()->with('success', 'Catégorie créée avec succès.');
    }

    public function updateCategorie(Request $request, Categorie $categorie)
    {
        $validated = $request->validate([
            'libelle' => 'required|string|max:191|unique:categories,libelle,' . $categorie->id,
        ]);

        $categorie->update($validated);

        return redirect()->back()->with('success', 'Catégorie modifiée avec succès.');
    }

    public function destroyCategorie(Categorie $categorie)
    {
        $categorie->delete();

        return redirect()->back()->with('success', 'Catégorie supprimée.');
    }

    // =========================================================================
    // 2. ACTIONS PRESTATIONS (Existant)
    // =========================================================================

    public function storePrestation(Request $request)
    {
        $validated = $request->validate([
            'categorie_id' => 'required|uuid|exists:categories,id',
            'libelle'      => 'required|string|max:191',
            'prix'         => 'required|integer|min:0',
            'duree'        => 'required|integer|min:1',
        ]);

        Prestation::create($validated);

        return redirect()->back()->with('success', 'Prestation enregistrée.');
    }

    public function updatePrestation(Request $request, Prestation $prestation)
    {
        $validated = $request->validate([
            'categorie_id' => 'required|uuid|exists:categories,id',
            'libelle'      => 'required|string|max:191',
            'prix'         => 'required|integer|min:0',
            'duree'        => 'required|integer|min:1',
        ]);

        $prestation->update($validated);

        return redirect()->back()->with('success', 'Prestation modifiée.');
    }

    public function destroyPrestation(Prestation $prestation)
    {
        $prestation->delete();

        return redirect()->back()->with('success', 'Prestation supprimée.');
    }

    // =========================================================================
    // 3. ACTIONS VARIANTES DE PRESTATIONS (Paramétrage avancé)
    // =========================================================================

    public function storePrestationVariante(Request $request, Prestation $prestation)
    {
        $validated = $request->validate([
            'nom'       => 'required|string|max:191',
            'valeurs'   => 'required|array|min:1',
            'est_actif' => 'boolean',
        ]);

        $prestation->variantes()->create($validated);

        return redirect()->back()->with('success', 'Variante ajoutée à la prestation.');
    }

    public function updatePrestationVariante(Request $request, PrestationVariante $variante)
    {
        $validated = $request->validate([
            'nom'       => 'required|string|max:191',
            'valeurs'   => 'required|array|min:1',
            'est_actif' => 'boolean',
        ]);

        $variante->update($validated);

        return redirect()->back()->with('success', 'Variante modifiée.');
    }

    public function togglePrestationVariante(PrestationVariante $variante)
    {
        $variante->update(['est_actif' => !$variante->est_actif]);

        return redirect()->back()->with('success', 'Statut de la variante mis à jour.');
    }

    public function destroyPrestationVariante(PrestationVariante $variante)
    {
        $variante->delete();

        return redirect()->back()->with('success', 'Variante supprimée.');
    }

    // =========================================================================
    // 4. ACTIONS OPTIONS DE PRESTATIONS & LIAISON STOCK
    // =========================================================================

    // Dans storePrestationOption(Request $request, Prestation$prestation)

public function storePrestationOption(Request $request, Prestation$prestation)
{
    $validated =$request->validate([
        'nom'            => 'required|string|max:191',
        'supp_prix'      => 'integer|min:0',
        'supp_duree'     => 'integer|min:0',
        'lier_stock'     => 'boolean',
        'produit_id'     => 'nullable|uuid|exists:produits,id',
        'quantite_stock' => 'nullable|integer|min:1',
    ]);

    // Si lié au stock, on s'assure que le prix reflète bien (prix_vente du produit * quantité) + éventuel supplément pose
    if (!empty($validated['lier_stock']) && !empty($validated['produit_id'])) {
        $produit = Produit::find($validated['produit_id']);
        $qte =$validated['quantite_stock'] ?? 1;
        // Si l'utilisateur a laissé supp_prix à 0 ou souhaite le calcul auto :
        if (($validated['supp_prix'] ?? 0) === 0 && $produit) {$validated['supp_prix'] = (int) ($produit->prix_vente * $qte);
        }
    }

    $prestation->options()->create($validated);

    return redirect()->back()->with('success', 'Option ajoutée à la prestation.');
}

    public function updatePrestationOption(Request $request, PrestationOption $option)
    {
        $validated = $request->validate([
            'nom'            => 'required|string|max:191',
            'supp_prix'      => 'integer|min:0',
            'supp_duree'     => 'integer|min:0',
            'lier_stock'     => 'boolean',
            'produit_id'     => 'nullable|uuid|exists:produits,id',
            'quantite_stock' => 'nullable|integer|min:1',
        ]);

        $option->update($validated);

        return redirect()->back()->with('success', 'Option modifiée.');
    }

    public function destroyPrestationOption(PrestationOption $option)
    {
        $option->delete();

        return redirect()->back()->with('success', 'Option supprimée.');
    }

    // =========================================================================
    // 5. ACTIONS CATÉGORIES DE PRODUITS
    // =========================================================================

    public function storeCategorieProduit(Request $request)
    {
        $validated = $request->validate([
            'nom'         => 'required|string|max:191',
            'parent_id'   => 'nullable|uuid|exists:categorie_produits,id',
            'description' => 'nullable|string',
            'est_actif'   => 'boolean',
        ]);

        CategorieProduit::create($validated);

        return redirect()->back()->with('success', 'Catégorie produit créée.');
    }

    public function updateCategorieProduit(Request $request, CategorieProduit $categorieProduit)
    {
        $validated = $request->validate([
            'nom'         => 'required|string|max:191',
            'parent_id'   => 'nullable|uuid|exists:categorie_produits,id',
            'description' => 'nullable|string',
            'est_actif'   => 'boolean',
        ]);

        $categorieProduit->update($validated);

        return redirect()->back()->with('success', 'Catégorie produit modifiée.');
    }

    public function destroyCategorieProduit(CategorieProduit $categorieProduit)
    {
        $categorieProduit->delete();

        return redirect()->back()->with('success', 'Catégorie produit supprimée.');
    }

    // =========================================================================
    // 6. ACTIONS VARIANTES DE PRODUITS
    // =========================================================================

    public function storeProduitVariante(Request $request)
    {
        $validated = $request->validate([
            'nom'       => 'required|string|max:191',
            'valeurs'   => 'required|array|min:1',
            'est_actif' => 'boolean',
        ]);

        ProduitVariante::create($validated);

        return redirect()->back()->with('success', 'Variante produit créée.');
    }

    public function updateProduitVariante(Request $request, ProduitVariante $produitVariante)
    {
        $validated = $request->validate([
            'nom'       => 'required|string|max:191',
            'valeurs'   => 'required|array|min:1',
            'est_actif' => 'boolean',
        ]);

        $produitVariante->update($validated);

        return redirect()->back()->with('success', 'Variante produit modifiée.');
    }

    public function destroyProduitVariante(ProduitVariante $produitVariante)
    {
        $produitVariante->delete();

        return redirect()->back()->with('success', 'Variante produit supprimée.');
    }

    // =========================================================================
    // 7. ACTIONS PRODUITS
    // =========================================================================

   public function storeProduit(Request $request)
{
    $validated = $request->validate([
        'categorie_produit_id' => 'nullable|uuid|exists:categorie_produits,id',
        'variant_id'           => 'nullable|uuid|exists:produit_variantes,id',
        'variant_valeur'       => 'nullable|string|max:191', // <-- Ajouté
        'nom'                  => 'required|string|max:191',
        'prix_achat'           => 'numeric|min:0',
        'prix_vente'           => 'required|numeric|min:0',
        'type_usage'           => 'in:vente,cabine,mixte',
        'stock'                => 'integer|min:0',
        'seuil_alerte'         => 'integer|min:0',
    ]);

    Produit::create($validated);

    return redirect()->back()->with('success', 'Produit enregistré.');
}

    public function updateProduit(Request $request, Produit $produit)
    {
        $validated = $request->validate([
            'categorie_produit_id' => 'nullable|uuid|exists:categorie_produits,id',
            'variant_id'           => 'nullable|uuid|exists:produit_variantes,id',
            'nom'                  => 'required|string|max:191',
            'prix_achat'           => 'numeric|min:0',
            'prix_vente'           => 'required|numeric|min:0',
            'type_usage'           => 'in:vente,cabine,mixte',
            'stock'                => 'integer|min:0',
            'variant_valeur'       => 'nullable|string|max:191',
            'seuil_alerte'         => 'integer|min:0',
            'statut'               => 'in:en_stock,rupture,masque',
        ]);

        $produit->update($validated);

        return redirect()->back()->with('success', 'Produit modifié.');
    }

    public function destroyProduit(Produit $produit)
    {
        $produit->delete();

        return redirect()->back()->with('success', 'Produit supprimé.');
    }
}