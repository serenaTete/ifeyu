<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Client;
use App\Models\Creneau;
use App\Models\Facture;
use App\Models\Praticienne;
use App\Models\Prestation;
use App\Models\PrestationOption;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use RuntimeException;

class VitrineReservationController extends Controller
{
    public function index()
    {
        $categories = Categorie::withCount('prestations')->orderBy('libelle')->get();

        $prestations = Prestation::with([
            'categorie',
            'variantes' => fn ($q) => $q->where('est_actif', true),
            'options'   => fn ($q) => $q->where('est_actif', true)->with('produit'),
        ])->orderBy('libelle')->get();

        $praticiennes = Praticienne::with([
            'categories:id,libelle',
            'creneaux' => fn ($q) => $q->where('statut', 'occupe')->whereDate('jour', '>=', now()->toDateString()),
        ])->where('statut', 'actif')->orderBy('nom')->get();

        return Inertia::render('Vitrine/Index', [
            'categories'   => $categories,
            'prestations'  => $prestations,
            'praticiennes' => $praticiennes,
        ]);
    }

    public function reserverEtPayer(Request $request)
    {
        $validated = $request->validate([
            'prenom'             => 'required|string|max:191',
            'nom'                => 'required|string|max:191',
            'telephone'          => 'required|string|max:30',
            'prestation_id'      => 'required|exists:prestations,id',
            'praticienne_id'     => 'nullable|exists:praticiennes,id',
            'jour'               => 'required|date|after_or_equal:today',
            'heure_debut'        => 'required|date_format:H:i',
            'variantes_choisies' => 'nullable|array',
            'option_ids'         => 'nullable|array',
            'option_ids.*'       => 'exists:prestation_options,id',
            'mode_paiement'      => 'nullable|in:especes,orange_money,mtn_momo,carte',
            'numero_paiement'    => 'nullable|string|max:30',
        ]);

        // Vérifier que la date et l'heure sont strictement supérieures à l'heure actuelle
        $dateHeureRdv = Carbon::parse($validated['jour'] . ' ' . $validated['heure_debut']);
        if ($dateHeureRdv->lte(now())) {
            return redirect()->back()->withErrors([
                'heure_debut' => "L'heure du rendez-vous doit être supérieure à l'heure actuelle (" . now()->format('d/m/Y à H:i') . ").",
            ]);
        }

        $prestation = Prestation::with([
            'categorie',
            'options' => fn ($q) => $q->where('est_actif', true)->with('produit'),
        ])->findOrFail($validated['prestation_id']);

        // 1. Vérification préalable du stock des options
        foreach ($prestation->options->whereIn('id', $validated['option_ids'] ?? []) as $opt) {
            if (!$opt->verifierStock()) {
                return redirect()->back()->withErrors([
                    'option_ids' => "L'option « {$opt->nom} » est momentanément indisponible (rupture de stock).",
                ]);
            }
        }

        $prixEstime = $prestation->calculerPrix($validated['variantes_choisies'] ?? [], $validated['option_ids'] ?? []);
        $dureeTotal = $prestation->calculerDuree($validated['variantes_choisies'] ?? [], $validated['option_ids'] ?? []);

        // 2. Recherche de la praticienne (choisie ou 1ère disponible)
        $praticienne = null;
        if (!empty($validated['praticienne_id'])) {
            $candidate = Praticienne::findOrFail($validated['praticienne_id']);
            if ($candidate->estHabilitee($prestation->categorie_id)
                && $candidate->verifierDisponibilite($validated['jour'], $validated['heure_debut'], $dureeTotal)
            ) {
                $praticienne = $candidate;
            }
        } else {
            $candidates = Praticienne::where('statut', 'actif')
                ->whereHas('categories', fn ($q) => $q->where('categories.id', $prestation->categorie_id))
                ->get();

            foreach ($candidates as $cand) {
                if ($cand->verifierDisponibilite($validated['jour'], $validated['heure_debut'], $dureeTotal)) {
                    $praticienne = $cand;
                    break;
                }
            }
        }

        if (!$praticienne) {
            return redirect()->back()->withErrors([
                'heure_debut' => 'Aucune praticienne qualifiée n’est disponible sur ce créneau. Veuillez choisir une autre heure.',
            ]);
        }

        try {
            $confirmation = DB::transaction(function () use (
                $validated, $prestation, $praticienne, $prixEstime, $dureeTotal
            ) {
                $client = Client::firstOrCreate(
                    ['telephone' => trim($validated['telephone'])],
                    ['prenom' => $validated['prenom'], 'nom' => $validated['nom']]
                );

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

                // Déstockage atomique
                $prestation->consommerStockOptions($validated['option_ids'] ?? []);

                // Verrouillage du créneau (la facture officielle sera générée par l'admin au salon)
                $creneau = Creneau::create([
                    'praticienne_id'     => $praticienne->id,
                    'prestation_id'      => $prestation->id,
                    'client_id'          => $client->id,
                    'jour'               => $validated['jour'],
                    'heure_debut'        => $validated['heure_debut'],
                    'duree'              => $dureeTotal,
                    'statut'             => 'occupe',
                    'variantes_choisies' => $validated['variantes_choisies'] ?? [],
                    'options_choisies'   => $optionsDetails,
                ]);

                return [
                    'client'      => $client,
                    'creneau'     => $creneau,
                    'praticienne' => $praticienne,
                    'prestation'  => $prestation,
                    'prix_estime' => $prixEstime,
                ];
            });
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors([
                'option_ids' => $e->getMessage(),
            ]);
        }

        return redirect()->back()->with([
            'confirmation_vitrine' => $confirmation,
        ]);
    }

    // Consulter les rendez-vous à venir d'une cliente via son numéro de téléphone
    public function mesReservations(Request $request)
    {
        $validated = $request->validate([
            'telephone' => 'required|string|max:30',
        ]);

        $client = Client::where('telephone', trim($validated['telephone']))->first();

        if (!$client) {
            return redirect()->back()->with([
                'mes_creneaux'      => [],
                'recherche_tel_msg' => 'Aucune réservation trouvée pour ce numéro.',
            ]);
        }

        $creneaux = Creneau::with(['prestation', 'praticienne'])
            ->where('client_id', $client->id)
            ->where('statut', 'occupe')
            ->whereDate('jour', '>=', now()->toDateString())
            ->orderBy('jour')
            ->orderBy('heure_debut')
            ->get()
            ->map(function ($cr) {
                $facture = Facture::where('client_id', $cr->client_id)
                    ->get()
                    ->first(fn ($f) => collect($f->prestations)->contains('creneau_id', $cr->id));

                $cr->peut_annuler = !$facture || (float) $facture->montant_paye === 0.0;
                return $cr;
            });

        return redirect()->back()->with([
            'mes_creneaux'      => $creneaux,
            'recherche_tel_msg' => $creneaux->isEmpty() ? 'Aucun rendez-vous à venir pour ce numéro.' : null,
        ]);
    }

    // Annulation du créneau par la cliente elle-même
    public function annulerParClient(Request $request, Creneau $creneau)
    {
        $creneau->load('client');

        $telSaisi = trim((string) $request->input('telephone'));
        $estProprietaire = $request->hasValidSignature()
            || ($telSaisi !== '' && $creneau->client?->telephone === $telSaisi);

        if (!$estProprietaire) {
            abort(403, 'Vous n’êtes pas autorisée à annuler cette réservation.');
        }

        $dateHeureRdv = Carbon::parse($creneau->jour . ' ' . $creneau->heure_debut);
        if ($dateHeureRdv->lte(now())) {
            return redirect()->back()->withErrors([
                'annulation_client' => 'Ce rendez-vous est déjà passé et ne peut plus être annulé.',
            ]);
        }

        $facture = Facture::where('client_id', $creneau->client_id)
            ->get()
            ->first(fn ($f) => collect($f->prestations)->contains('creneau_id', $creneau->id));

        if ($facture && (float) $facture->montant_paye > 0) {
            return redirect()->back()->withErrors([
                'annulation_client' => 'Ce rendez-vous a déjà fait l’objet d’un règlement. Veuillez contacter le salon au 699 81 49 92.',
            ]);
        }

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
                $facture->delete();
            }

            $creneau->delete();
        });

        return redirect()->back()->with([
            'success_annulation_client' => 'Votre rendez-vous a bien été annulé et le créneau a été libéré.',
        ]);
    }
}