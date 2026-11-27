<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1. Table Clients (si elle n'existe pas encore dans votre base)
        if (!Schema::hasTable('clients')) {
            Schema::create('clients', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('prenom');
                $table->string('nom');
                $table->string('telephone')->unique();
                $table->string('email')->nullable();
                $table->timestamps();
            });
        }

        // 2. Table Praticiennes
        if (!Schema::hasTable('praticiennes')) {
            Schema::create('praticiennes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('nom');
                $table->string('prenom');
                $table->string('telephone')->nullable();
                $table->string('role')->default('Praticienne');
                $table->enum('statut', ['actif', 'en_conge', 'inactif'])->default('actif');
                $table->timestamps();
            });
        }

        // 3. Table pivot Catégorie <-> Praticienne
        if (!Schema::hasTable('categorie_praticienne')) {
            Schema::create('categorie_praticienne', function (Blueprint $table) {
                $table->foreignUuid('categorie_id')->constrained('categories')->cascadeOnDelete();
                $table->foreignUuid('praticienne_id')->constrained('praticiennes')->cascadeOnDelete();
                $table->primary(['categorie_id', 'praticienne_id']);
            });
        }

        // 4. Table Créneaux
        if (!Schema::hasTable('creneaux')) {
            Schema::create('creneaux', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('praticienne_id')->constrained('praticiennes')->cascadeOnDelete();
                $table->foreignUuid('prestation_id')->nullable()->constrained('prestations')->nullOnDelete();
                $table->foreignUuid('client_id')->nullable()->constrained('clients')->nullOnDelete();
                $table->date('jour');
                $table->time('heure_debut');
                $table->integer('duree');
                $table->enum('statut', ['libre', 'occupe'])->default('libre');
                $table->json('variantes_choisies')->nullable();
                $table->json('options_choisies')->nullable();
                $table->timestamps();
            });
        }

        // 5. Table Factures
        if (!Schema::hasTable('factures')) {
            Schema::create('factures', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('numero')->unique();
                $table->foreignUuid('client_id')->constrained('clients');
                $table->date('date');
                $table->json('prestations')->nullable();
                $table->json('produits')->nullable();
                $table->decimal('sous_total', 12, 2)->default(0);
                $table->decimal('remise', 12, 2)->default(0);
                $table->decimal('montant_total', 12, 2)->default(0);
                $table->decimal('montant_paye', 12, 2)->default(0);
                $table->decimal('reste_a_payer', 12, 2)->default(0);
                $table->enum('statut', ['brouillon', 'impayee', 'partielle', 'soldee', 'annulee'])->default('impayee');
                $table->timestamps();
            });
        }

        // 6. Table Paiements
        if (!Schema::hasTable('paiements')) {
            Schema::create('paiements', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('facture_id')->constrained('factures')->cascadeOnDelete();
                $table->string('reference_recu')->unique();
                $table->decimal('montant', 12, 2);
                $table->enum('mode_paiement', ['especes', 'orange_money', 'mtn_momo', 'carte', 'virement']);
                $table->dateTime('date_paiement');
                $table->string('reference_transaction')->nullable();
                $table->timestamps();
            });
        }

        // 7. Table Créances
        if (!Schema::hasTable('creances')) {
            Schema::create('creances', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('client_id')->constrained('clients')->cascadeOnDelete();
                $table->foreignUuid('facture_id')->constrained('factures')->cascadeOnDelete();
                $table->decimal('montant_initial', 12, 2);
                $table->decimal('montant_restant', 12, 2);
                $table->date('date_echeance');
                $table->enum('statut', ['en_cours', 'en_retard', 'reglee'])->default('en_cours');
                $table->boolean('reglee')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('creances');
        Schema::dropIfExists('paiements');
        Schema::dropIfExists('factures');
        Schema::dropIfExists('creneaux');
        Schema::dropIfExists('categorie_praticienne');
        Schema::dropIfExists('praticiennes');
    }
};