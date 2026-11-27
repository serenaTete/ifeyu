<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CategorieController;
use App\Http\Controllers\Api\PrestationController;
use App\Http\Controllers\Api\Produits\CategorieProduitController;
use App\Http\Controllers\Api\Produits\ProduitController;
use App\Http\Controllers\Api\Produits\ProduitVarianteController;
use App\Http\Controllers\Api\PraticienneController;
use App\Http\Controllers\Api\CreneauController;
use App\Http\Controllers\Api\AffectationPrestationController;
use App\Http\Controllers\Api\FacturationController;

Route::prefix('v1')->group(function () {
    // 1. Praticiennes & Habilitations
    Route::apiResource('praticiennes', PraticienneController::class);
    Route::get('praticiennes/{praticienne}/disponibilites', [PraticienneController::class, 'verifierDisponibilite']);

    // 2. Créneaux horaires
    Route::apiResource('creneaux', CreneauController::class);

    // 3. Diagramme de séquences : Affectation d'une prestation (Recherche praticienne + Confirmation créneau)
    Route::post('affectations/rechercher-praticiennes', [AffectationPrestationController::class, 'rechercherPraticiennes']);
    Route::post('affectations/confirmer', [AffectationPrestationController::class, 'confirmerAffectation']);

    // 4. Factures, Paiements (Reçus) & Créances
    Route::get('factures', [FacturationController::class, 'index']);
    Route::get('factures/{facture}', [FacturationController::class, 'show']);
    Route::post('factures/{facture}/encaisser', [FacturationController::class, 'encaisser']);
    Route::get('clients/{client}/creances', [FacturationController::class, 'creancesClient']);
});


// Routes publiques (Site web dynamique & Application cliente)
Route::get('categories', [CategorieController::class, 'index']);
Route::get('prestations', [PrestationController::class, 'index']);
Route::get('prestations/{prestation}', [PrestationController::class, 'show']);
Route::post('prestations/{prestation}/simuler', [PrestationController::class, 'simuler']);

Route::get('categorie-produits', [CategorieProduitController::class, 'index']);
Route::get('produits', [ProduitController::class, 'index']);
Route::get('produits/{produit}', [ProduitController::class, 'show']);

// Routes protégées pour l'Admin
Route::middleware('auth:sanctum')->group(function () {
    // Gestion des catégories de prestations (existant)
    Route::apiResource('categories', CategorieController::class)->except(['index', 'show']);

    // Gestion et paramétrage des prestations
    Route::apiResource('prestations', PrestationController::class)->except(['index', 'show']);
    Route::patch('prestation-variantes/{variante}/activer', [PrestationController::class, 'toggleVariante']);

    // Gestion des catégories de produits, variantes produits et produits
    Route::apiResource('categorie-produits', CategorieProduitController::class)->except(['index', 'show']);
    Route::apiResource('produit-variantes', ProduitVarianteController::class)->except(['show']);
    Route::apiResource('produits', ProduitController::class)->except(['index', 'show']);

    // Paramétrage séparé des variantes et options d'une prestation existante
Route::post('prestations/{prestation}/variantes', [PrestationController::class, 'storeVariante']);
Route::put('prestation-variantes/{variante}', [PrestationController::class, 'updateVariante']);
Route::delete('prestation-variantes/{variante}', [PrestationController::class, 'destroyVariante']);

Route::post('prestations/{prestation}/options', [PrestationController::class, 'storeOption']);
Route::put('prestation-options/{option}', [PrestationController::class, 'updateOption']);
Route::delete('prestation-options/{option}', [PrestationController::class, 'destroyOption']);
});