<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Table des catégories de produits
        Schema::create('categorie_produits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('parent_id')
                  ->nullable()
                  ->constrained('categorie_produits')
                  ->nullOnDelete();
            $table->string('nom');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->boolean('est_actif')->default(true);
            $table->timestamps();
        });

        // 2. Table des variantes produits (créée avant 'produits' car 'produits' porte variant_id)
        Schema::create('produit_variantes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nom'); // Ex: "Teinte", "Contenance", "Longueur"
            $table->json('valeurs'); // Ex: [{"libelle": "Noir #1B", "stock": 20}, {"libelle": "Châtain #4", "stock": 12}]
            $table->boolean('est_actif')->default(true);
            $table->timestamps();
        });

        // 3. Table des produits (reliée à categorie_produits et à produit_variantes via variant_id)
        Schema::create('produits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('categorie_produit_id')
                  ->nullable()
                  ->constrained('categorie_produits')
                  ->nullOnDelete();
            $table->foreignUuid('variant_id')
                  ->nullable()
                  ->constrained('produit_variantes')
                  ->nullOnDelete();
            $table->string('nom');
            $table->string('sku')->unique()->nullable();
            $table->text('description')->nullable();
            $table->decimal('prix_achat', 10, 2)->default(0);
            $table->decimal('prix_vente', 10, 2);
            $table->decimal('prix_promo', 10, 2)->nullable();
            $table->enum('type_usage', ['vente', 'cabine', 'mixte'])->default('vente');
            $table->integer('stock')->default(0);
            $table->integer('seuil_alerte')->default(3);
            $table->json('visuels')->nullable();
            $table->enum('statut', ['en_stock', 'rupture', 'masque'])->default('en_stock');
            $table->timestamps();
        });

        // 4. Table des prestations (reliée à votre table existante 'categories')
        Schema::create('prestations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('categorie_id')
                  ->constrained('categories')
                  ->cascadeOnDelete();
            $table->string('libelle');
            $table->decimal('prix', 10, 2);
            $table->integer('duree'); // en minutes
            $table->text('description')->nullable();
            $table->json('visuels')->nullable();
            $table->boolean('exiger_acompte')->default(false);
            $table->decimal('taux_acompte', 5, 2)->nullable();
            $table->enum('statut', ['actif', 'interne', 'brouillon'])->default('actif');
            $table->timestamps();
        });

        // 5. Table des variantes de prestations
        Schema::create('prestation_variantes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('prestation_id')
                  ->constrained('prestations')
                  ->cascadeOnDelete();
            $table->string('nom');
            $table->json('valeurs');
            $table->boolean('est_actif')->default(true);
            $table->timestamps();
        });

        // 6. Table des options de prestations
        Schema::create('prestation_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('prestation_id')
                  ->constrained('prestations')
                  ->cascadeOnDelete();
            $table->string('nom');
            $table->integer('supp_prix')->default(0);
            $table->integer('supp_duree')->default(0);
            $table->boolean('lier_stock')->default(false);
            $table->foreignUuid('produit_id')
                  ->nullable()
                  ->constrained('produits')
                  ->nullOnDelete();
            $table->integer('quantite_stock')->nullable();
            $table->boolean('est_actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prestation_options');
        Schema::dropIfExists('prestation_variantes');
        Schema::dropIfExists('prestations');
        Schema::dropIfExists('produits');
        Schema::dropIfExists('produit_variantes');
        Schema::dropIfExists('categorie_produits');
    }
};