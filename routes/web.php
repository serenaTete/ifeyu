<?php

use App\Http\Controllers\PrestationDashboardController;
use App\Http\Controllers\PraticienneDashboardController;
use App\Http\Controllers\ReservationAdminController;
use App\Http\Controllers\VitrineReservationController;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Models\Facture;

// Page d'accueil & réservation publique du site vitrine (Parcours 2)
Route::get('/', [VitrineReservationController::class, 'index'])->name('vitrine.index');
Route::post('/reservation-en-ligne', [VitrineReservationController::class, 'reserverEtPayer'])
    ->name('vitrine.reserver');

// Redirection du lien Tableau de bord du menu vers le catalogue
Route::redirect('/dashboard', '/dashboard/prestations')->name('dashboard');
Route::get('/factures/{facture}/imprimer', function (Request $request, Facture $facture) {
    // Décommentez les 3 lignes ci-dessous dès que votre authentification admin est activée :
    // if (!auth()->check() && !$request->hasValidSignature()) {
    //     abort(403, 'Accès non autorisé à cette facture.');
    // }

    $facture->load(['client', 'paiements']);
    return view('factures.imprimer', compact('facture'));
})->name('factures.imprimer');
// Réservations & Caisse Admin (Parcours 1)
Route::prefix('admin/reservations')->name('admin.reservations.')->group(function () {
    Route::get('/', [ReservationAdminController::class, 'index'])->name('index');
    Route::post('/clients', [ReservationAdminController::class, 'storeClient'])->name('clients.store');
    Route::post('/confirmer', [ReservationAdminController::class, 'confirmer'])->name('confirmer');
    Route::post('/creneaux/{creneau}/facturer', [ReservationAdminController::class, 'facturerCreneau'])
        ->name('creneaux.facturer');
        Route::delete('/creneaux/{creneau}', [ReservationAdminController::class, 'annulerCreneau'])
        ->name('creneaux.annuler');
    Route::post('/factures/{facture}/encaisser', [ReservationAdminController::class, 'encaisser'])->name('factures.encaisser');
});

// Staff & Habilitations (Options 1, 2 et 3)
Route::get('/praticiennes', [PraticienneDashboardController::class, 'index'])->name('praticiennes.index');
Route::post('/praticiennes', [PraticienneDashboardController::class, 'store'])->name('praticiennes.store');
Route::put('/praticiennes/{praticienne}', [PraticienneDashboardController::class, 'update'])->name('praticiennes.update');
Route::delete('/praticiennes/{praticienne}', [PraticienneDashboardController::class, 'destroy'])->name('praticiennes.destroy');
Route::put('/categories/{categorie}/praticiennes', [PraticienneDashboardController::class, 'syncCategoriePraticiennes'])
    ->name('categories.praticiennes.sync');

// Vue principale Dashboard Prestations & Paramétrage
Route::get('/dashboard/prestations', [PrestationDashboardController::class, 'index'])->name('prestations.index');

// Catégories de Prestations
Route::post('/categories', [PrestationDashboardController::class, 'storeCategorie'])->name('categories.store');
Route::put('/categories/{categorie}', [PrestationDashboardController::class, 'updateCategorie'])->name('categories.update');
Route::delete('/categories/{categorie}', [PrestationDashboardController::class, 'destroyCategorie'])->name('categories.destroy');

// Prestations (création, paramétrage/modification, suppression)
Route::post('/prestations', [PrestationDashboardController::class, 'storePrestation'])->name('prestations.store');
Route::put('/prestations/{prestation}', [PrestationDashboardController::class, 'updatePrestation'])->name('prestations.update');
Route::delete('/prestations/{prestation}', [PrestationDashboardController::class, 'destroyPrestation'])->name('prestations.destroy');

// Variantes de Prestations (ajout, modification, activation, suppression séparés)
Route::post('/prestations/{prestation}/variantes', [PrestationDashboardController::class, 'storePrestationVariante'])->name('prestations.variantes.store');
Route::put('/prestation-variantes/{variante}', [PrestationDashboardController::class, 'updatePrestationVariante'])->name('prestations.variantes.update');
Route::patch('/prestation-variantes/{variante}/activer', [PrestationDashboardController::class, 'togglePrestationVariante'])->name('prestations.variantes.toggle');
Route::delete('/prestation-variantes/{variante}', [PrestationDashboardController::class, 'destroyPrestationVariante'])->name('prestations.variantes.destroy');

// Options de Prestations (ajout, modification, liaison stock, suppression séparés)
Route::post('/prestations/{prestation}/options', [PrestationDashboardController::class, 'storePrestationOption'])->name('prestations.options.store');
Route::put('/prestation-options/{option}', [PrestationDashboardController::class, 'updatePrestationOption'])->name('prestations.options.update');
Route::delete('/prestation-options/{option}', [PrestationDashboardController::class, 'destroyPrestationOption'])->name('prestations.options.destroy');

// Catégories de Produits
Route::post('/categorie-produits', [PrestationDashboardController::class, 'storeCategorieProduit'])->name('categorie-produits.store');
Route::put('/categorie-produits/{categorieProduit}', [PrestationDashboardController::class, 'updateCategorieProduit'])->name('categorie-produits.update');
Route::delete('/categorie-produits/{categorieProduit}', [PrestationDashboardController::class, 'destroyCategorieProduit'])->name('categorie-produits.destroy');

// Variantes de Produits
Route::post('/produit-variantes', [PrestationDashboardController::class, 'storeProduitVariante'])->name('produit-variantes.store');
Route::put('/produit-variantes/{produitVariante}', [PrestationDashboardController::class, 'updateProduitVariante'])->name('produit-variantes.update');
Route::delete('/produit-variantes/{produitVariante}', [PrestationDashboardController::class, 'destroyProduitVariante'])->name('produit-variantes.destroy');

// Produits
Route::post('/produits', [PrestationDashboardController::class, 'storeProduit'])->name('produits.store');
Route::put('/produits/{produit}', [PrestationDashboardController::class, 'updateProduit'])->name('produits.update');
Route::delete('/produits/{produit}', [PrestationDashboardController::class, 'destroyProduit'])->name('produits.destroy');