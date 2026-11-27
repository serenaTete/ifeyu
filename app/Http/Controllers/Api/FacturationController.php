<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Creance;
use App\Models\Facture;
use App\Models\Paiement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FacturationController extends Controller
{
    public function index()
    {
        return response()->json(Facture::with(['client', 'paiements', 'creance'])->latest()->get());
    }

    public function show(Facture $facture)
    {
        return response()->json($facture->load(['client', 'paiements', 'creance']));
    }

    public function encaisser(Request $request, Facture $facture)
    {
        $validated = $request->validate([
            'montant_verse'         => 'required|numeric|min:0|max:' . $facture->reste_a_payer,
            'mode_paiement'         => 'required|in:especes,orange_money,mtn_momo,carte,virement',
            'reference_transaction' => 'nullable|string|max:191',
            'date_echeance'         => 'nullable|date|after_or_equal:today',
        ]);

        return DB::transaction(function () use ($facture, $validated) {
            $paiement = null;

            // 1. Génération du reçu de paiement si montant > 0[cite: 2]
            if ($validated['montant_verse'] > 0) {
                $paiement = Paiement::create([
                    'facture_id'            => $facture->id,
                    'reference_recu'        => 'REC-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4)),
                    'montant'               => $validated['montant_verse'],
                    'mode_paiement'         => $validated['mode_paiement'],
                    'date_paiement'         => now(),
                    'reference_transaction' => $validated['reference_transaction'] ?? null,
                ]);

                $facture->montant_paye  += $validated['montant_verse'];
                $facture->reste_a_payer  = max(0, $facture->montant_total - $facture->montant_paye);
            }

            // 2. Mise à jour du statut de la facture[cite: 3]
            $facture->statut = match (true) {
                $facture->reste_a_payer == 0 => 'soldee',
                $facture->montant_paye > 0   => 'partielle',
                default                      => 'impayee',
            };
            $facture->save();

            // 3. Création / Mise à jour de la créance si reste_a_payer > 0[cite: 2]
            if ($facture->reste_a_payer > 0) {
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
            } else {
                Creance::where('facture_id', $facture->id)->update([
                    'montant_restant' => 0,
                    'statut'          => 'reglee',
                    'reglee'          => true,
                ]);
            }

            return response()->json([
                'facture'  => $facture->fresh(['paiements', 'creance']),
                'paiement' => $paiement,
            ]);
        });
    }

    public function creancesClient(string $clientId)
    {
        return response()->json(
            Creance::with('facture')
                ->where('client_id', $clientId)
                ->where('reglee', false)
                ->get()
        );
    }
}