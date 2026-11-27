<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Client;
use App\Models\Creance;
use App\Models\Creneau;
use App\Models\Facture;
use App\Models\Paiement;
use App\Models\Praticienne;
use App\Models\Prestation;
use App\Models\PrestationOption;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;

class ReservationAdminController extends Controller
{
    public function index()
    {
        $clients = Client::with('creances')
            ->orderBy('nom')
            ->get();

        $categories = Categorie::orderBy('libelle')->get();

        $prestations = Prestation::with([
            'categorie',
            'variantes' => fn ($q) => $q->where('est_actif', true),
            'options'   => fn ($q) => $q->where('est_actif', true)->with('produit'),
        ])->orderBy('libelle')->get();

        $praticiennes = Praticienne::with([
            'categories:id,libelle',
            'creneaux' => fn ($q) => $q->where('statut', 'occupe')->whereDate('jour', '>=', now()->toDateString()),
        ])->where('statut', 'actif')->orderBy('nom')->get();

        // Tous les rendez-vous actifs du jour et à venir (site vitrine + admin)
        $creneaux = Creneau::with(['client', 'praticienne', 'prestation'])
            ->where('statut', 'occupe')
            ->whereDate('jour', '>=', now()->toDateString())
            ->orderBy('jour')
            ->orderBy('heure_debut')
            ->get();

        // Factures récentes
        $factures = Facture::with(['client', 'paiements'])
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return Inertia::render('Reservations/Index', [
            'clients'      => $clients,
            'categories'   => $categories,
            'prestations'  => $prestations,
            'praticiennes' => $praticiennes,
            'creneaux'     => $creneaux,
            'factures'     => $factures,
        ]);
    }

    // Création rapide d'une fiche cliente sans quitter le parcours
    public function storeClient(Request $request)
    {
        $validated = $request->validate([
            'prenom'    => 'required|string|max:191',
            'nom'       => 'required|string|max:191',
            'telephone' => 'required|string|max:30|unique:clients,telephone',
            'email'     => 'nullable|email|max:191',
        ]);

        $client = Client::create($validated);

        return redirect()->back()->with([
            'success'       => "Cliente {$client->prenom} {$client->nom} ajoutée.",
            'new_client_id' => $client->id,
        ]);
    }

    // Confirmation de l'affectation côté Admin : Créneau + Déstockage + Facture liée via creneau_id
    public function confirmer(Request $request)
    {
        $validated = $request->validate([
            'client_id'          => 'required|uuid|exists:clients,id',
            'praticienne_id'     => 'required|uuid|exists:praticiennes,id',
            'prestation_id'      => 'required|uuid|exists:prestations,id',
            'jour'               => 'required|date|after_or_equal:today',
            'heure_debut'        => 'required|date_format:H:i',
            'variantes_choisies' => 'nullable|array',
            'option_ids'         => 'nullable|array',
            'option_ids.*'       => 'uuid|exists:prestation_options,id',
            'remise'             => 'nullable|numeric|min:0',
        ]);

        // Vérifier que la date et l'heure sont strictement supérieures à l'heure actuelle
        $dateHeureRdv = Carbon::parse($validated['jour'] . ' ' . $validated['heure_debut']);
        if ($dateHeureRdv->lte(now())) {
            return redirect()->back()->withErrors([
                'heure_debut' => "L'heure du rendez-vous doit être supérieure à l'heure actuelle (" . now()->format('d/m/Y à H:i') . ").",
            ]);
        }

        $prestation  = Prestation::with(['categorie', 'options.produit'])->findOrFail($validated['prestation_id']);
        $praticienne = Praticienne::findOrFail($validated['praticienne_id']);

        if (!$praticienne->estHabilitee($prestation->categorie_id)) {
            return redirect()->back()->withErrors([
                'praticienne_id' => "Cette praticienne n'est pas habilitée pour la catégorie « {$prestation->categorie->libelle} ».",
            ]);
        }

        foreach ($prestation->options->whereIn('id', $validated['option_ids'] ?? []) as $opt) {
            if (!$opt->verifierStock()) {
                return redirect()->back()->withErrors([
                    'heure_debut' => "Stock insuffisant pour l'option « {$opt->nom} ».",
                ]);
            }
        }

        $sousTotal  = $prestation->calculerPrix($validated['variantes_choisies'] ?? [], $validated['option_ids'] ?? []);
        $remise     = min($sousTotal, (float) ($validated['remise'] ?? 0));
        $prixFinal  = max(0, $sousTotal - $remise);
        $dureeTotal = $prestation->calculerDuree($validated['variantes_choisies'] ?? [], $validated['option_ids'] ?? []);

        if (!$praticienne->verifierDisponibilite($validated['jour'], $validated['heure_debut'], $dureeTotal)) {
            return redirect()->back()->withErrors([
                'heure_debut' => 'Créneau occupé pour cette praticienne sur cette plage horaire.',
            ]);
        }

        try {
            $factureCreee = DB::transaction(function () use (
                $validated, $prestation, $praticienne, $sousTotal, $remise, $prixFinal, $dureeTotal
            ) {
                $optionsDetails = $prestation->options()
                    ->with('produit')
                    ->whereIn('id', $validated['option_ids'] ?? [])
                    ->get()
                    ->map(fn ($opt) => [
                        'id'          => $opt->id,
                        'nom'         => $opt->nom,
                        'supp_prix'   => $opt->supp_prix,
                        'supp_duree'  => $opt->supp_duree,
                        'prix_total'  => $opt->calculerPrixTotal(),
                        'produit_nom' => $opt->produit?->nom,
                        'qte_produit' => $opt->lier_stock ? ($opt->quantite_stock ?? 1) : 0,
                    ])
                    ->toArray();

                $creneau = Creneau::create([
                    'praticienne_id'     => $praticienne->id,
                    'prestation_id'      => $prestation->id,
                    'client_id'          => $validated['client_id'],
                    'jour'               => $validated['jour'],
                    'heure_debut'        => $validated['heure_debut'],
                    'duree'              => $dureeTotal,
                    'statut'             => 'occupe',
                    'variantes_choisies' => $validated['variantes_choisies'] ?? [],
                    'options_choisies'   => $optionsDetails,
                ]);

                $prestation->consommerStockOptions($validated['option_ids'] ?? []);

                return Facture::create([
                    'numero'        => 'FAC-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4)),
                    'client_id'     => $validated['client_id'],
                    'date'          => now()->toDateString(),
                    'prestations'   => [[
                        'creneau_id'    => $creneau->id,
                        'prestation_id' => $prestation->id,
                        'categorie'     => $prestation->categorie?->libelle,
                        'libelle'       => $prestation->libelle,
                        'prix_base'     => $prestation->prix,
                        'praticienne'   => $praticienne->prenom . ' ' . $praticienne->nom,
                        'jour_rdv'      => $validated['jour'],
                        'heure_rdv'     => $validated['heure_debut'],
                        'variantes'     => $validated['variantes_choisies'] ?? [],
                        'options'       => $optionsDetails,
                        'duree'         => $dureeTotal,
                        'prix_final'    => $prixFinal,
                    ]],
                    'produits'      => [],
                    'sous_total'    => $sousTotal,
                    'remise'        => $remise,
                    'montant_total' => $prixFinal,
                    'montant_paye'  => 0,
                    'reste_a_payer' => $prixFinal,
                    'statut'        => 'impayee',
                ]);
            });
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors([
                'heure_debut' => $e->getMessage(),
            ]);
        }

        return redirect()->back()->with([
            'success'        => 'Rendez-vous confirmé et créneau verrouillé.',
            'facture_active' => $factureCreee->load(['client', 'paiements']),
        ]);
    }

    // Générer la facture officielle d'un rendez-vous réservé en ligne
    public function facturerCreneau(Creneau $creneau)
    {
        $creneau->load(['client', 'praticienne', 'prestation.categorie']);

        $factureExistante = Facture::where('client_id', $creneau->client_id)
            ->get()
            ->first(fn ($f) => collect($f->prestations)->contains('creneau_id', $creneau->id));

        if ($factureExistante) {
            return redirect()->back()->with([
                'facture_active' => $factureExistante->load(['client', 'paiements']),
            ]);
        }

        $prestation = $creneau->prestation;
        $prixBase   = (float) ($prestation?->prix ?? 0);

        $suppVariantes = collect($creneau->variantes_choisies ?? [])
            ->sum(fn ($v) => (float) ($v['supp_prix'] ?? 0));

        $suppOptions = collect($creneau->options_choisies ?? [])
            ->sum(fn ($o) => (float) ($o['prix_total'] ?? $o['supp_prix'] ?? 0));

        $sousTotal = $prixBase + $suppVariantes + $suppOptions;

        $facture = Facture::create([
            'numero'        => 'FAC-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4)),
            'client_id'     => $creneau->client_id,
            'date'          => now()->toDateString(),
            'prestations'   => [[
                'creneau_id'    => $creneau->id,
                'prestation_id' => $creneau->prestation_id,
                'categorie'     => $prestation?->categorie?->libelle,
                'libelle'       => $prestation?->libelle ?? 'Prestation',
                'prix_base'     => $prixBase,
                'praticienne'   => $creneau->praticienne
                    ? $creneau->praticienne->prenom . ' ' . $creneau->praticienne->nom
                    : 'Non assignée',
                'jour_rdv'      => $creneau->jour,
                'heure_rdv'     => substr($creneau->heure_debut, 0, 5),
                'variantes'     => $creneau->variantes_choisies ?? [],
                'options'       => $creneau->options_choisies ?? [],
                'duree'         => $creneau->duree,
                'prix_final'    => $sousTotal,
            ]],
            'produits'      => [],
            'sous_total'    => $sousTotal,
            'remise'        => 0,
            'montant_total' => $sousTotal,
            'montant_paye'  => 0,
            'reste_a_payer' => $sousTotal,
            'statut'        => 'impayee',
        ]);

        return redirect()->back()->with([
            'success'        => "Facture {$facture->numero} générée avec succès.",
            'facture_active' => $facture->load(['client', 'paiements']),
        ]);
    }

    // Encaissement flexible (Total, Acompte avec créance, ou Paiement différé à 0 FCFA)
    public function encaisser(Request $request, Facture $facture)
    {
        $validated = $request->validate([
            'montant_verse'         => 'required|numeric|min:0|max:' . $facture->reste_a_payer,
            'mode_paiement'         => 'required|in:especes,orange_money,mtn_momo,carte,virement',
            'reference_transaction' => 'nullable|string|max:191',
            'ouvrir_creance'        => 'boolean',
            'date_echeance'         => 'nullable|date|after_or_equal:today',
        ]);

        $resultat = DB::transaction(function () use ($facture, $validated) {
            $paiement = null;

            if ($validated['montant_verse'] > 0) {
                $paiement = Paiement::create([
                    'facture_id'            => $facture->id,
                    'reference_recu'        => 'REC-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4)),
                    'montant'               => $validated['montant_verse'],
                    'mode_paiement'         => $validated['mode_paiement'],
                    'date_paiement'         => now(),
                    'reference_transaction' => $validated['reference_transaction'] ?? null,
                ]);

                $facture->montant_paye += $validated['montant_verse'];
                $facture->reste_a_payer = max(0, $facture->montant_total - $facture->montant_paye);
            }

            $facture->statut = match (true) {
                $facture->reste_a_payer == 0 => 'soldee',
                $facture->montant_paye > 0   => 'partielle',
                default                      => 'impayee',
            };
            $facture->save();

            if ($facture->reste_a_payer > 0 && ($validated['ouvrir_creance'] ?? false)) {
                Creance::updateOrCreate(
                    ['facture_id' => $facture->id],
                    [
                        'client_id'       => $facture->client_id,
                        'montant_initial' => $facture->montant_total,
                        'montant_restant' => $facture->reste_a_payer,
                        'date_echeance'   => $validated['date_echeance'] ?? now()->addDays(7)->toDateString(),
                        'statut'          => 'en_cours',
                        'reglee'          => false,
                    ]
                );
            } elseif ($facture->reste_a_payer == 0) {
                Creance::where('facture_id', $facture->id)->update([
                    'montant_restant' => 0,
                    'statut'          => 'reglee',
                    'reglee'          => true,
                ]);
            }

            return [
                'facture'  => $facture->fresh(['client', 'paiements']),
                'paiement' => $paiement,
            ];
        });

        return redirect()->back()->with([
            'success'        => $resultat['paiement']
                ? "Encaissement validé — Reçu {$resultat['paiement']->reference_recu} généré."
                : 'Facture enregistrée en paiement différé.',
            'facture_active' => $resultat['facture'],
            'dernier_recu'   => $resultat['paiement'],
        ]);
    }

    // Annulation d'un rendez-vous : restitution stock + libération créneau + notification WhatsApp
    public function annulerCreneau(Creneau $creneau)
    {
        $creneau->load(['client', 'prestation']);

        $facture = Facture::where('client_id', $creneau->client_id)
            ->get()
            ->first(fn ($f) => collect($f->prestations)->contains('creneau_id', $creneau->id));

        if ($facture && (float) $facture->montant_paye > 0) {
            return redirect()->back()->withErrors([
                'annulation' => "Impossible d'annuler : un règlement a déjà été encaissé sur la facture {$facture->numero}.",
            ]);
        }

        $tel = preg_replace('/[^0-9]/', '', $creneau->client->telephone ?? '');
        if (strlen($tel) === 9) {
            $tel = '237' . $tel;
        }

        $dateFormatee  = Carbon::parse($creneau->jour)->format('d/m/Y');
        $heureFormatee = substr($creneau->heure_debut, 0, 5);
        $soin          = $creneau->prestation->libelle ?? 'votre soin';
        $prenom        = $creneau->client->prenom ?? 'Cliente';
        $lienVitrine   = url('/');

        $message = urlencode(
            "Bonjour {$prenom},\n\n" .
            "Nous vous informons que votre rendez-vous chez *Ifeyu Beauty* pour *{$soin}* prévu le *{$dateFormatee} à {$heureFormatee}* a été annulé.\n\n" .
            "Vous pouvez reprendre rendez-vous directement ici : {$lienVitrine}\n" .
            "Ou répondez à ce message pour reprogrammer ensemble.\n\n" .
            "À très bientôt,\nL'équipe Ifeyu Beauty"
        );

        $whatsappUrl = $tel ? "https://wa.me/{$tel}?text={$message}" : null;

        DB::transaction(function () use ($creneau, $facture) {
            foreach (($creneau->options_choisies ?? []) as $optData) {
                if (!empty($optData['id'])) {
                    $option = PrestationOption::with('produit')->find($optData['id']);
                    if ($option && $option->lier_stock && $option->produit) {
                        $qte = (int) ($optData['qte_produit'] ?? $option->quantite_stock ?? 1);
                        $option->produit->increment('stock', $qte);
                    }
                }
            }

            if ($facture) {
                Creance::where('facture_id', $facture->id)->delete();
                $facture->delete();
            }

            $creneau->delete();
        });

        return redirect()->back()->with([
            'success'             => 'Réservation annulée et créneau libéré.',
            'whatsapp_annulation' => $whatsappUrl,
        ]);
    }
}