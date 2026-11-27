<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Facture {{ $facture->numero }} - Ifeyu Beauty</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: white !important; padding: 0 !important; }
            .invoice-sheet { box-shadow: none !important; border: none !important; }
        }
    </style>
</head>
<body class="bg-gray-100 py-8 px-4 text-gray-800 font-sans">

    @php
        $clientNom = trim(($facture->client->prenom ?? '') . ' ' . ($facture->client->nom ?? ''));
        $clientTel = $facture->client->telephone ?? '';

        $telWhatsapp = preg_replace('/[^0-9]/', '', $clientTel);
        if (strlen($telWhatsapp) === 9) {
            $telWhatsapp = '237' . $telWhatsapp;
        }

        $prestationsList = is_array($facture->prestations) ? $facture->prestations : [];

        // Construction du résumé détaillé pour WhatsApp
        $lignesDetails = [];
        foreach ($prestationsList as $item) {
            $ligne = "• " . ($item['libelle'] ?? 'Prestation');
            if (!empty($item['praticienne'])) {
                $ligne .= " (Praticienne : {$item['praticienne']})";
            }
            if (!empty($item['jour_rdv'])) {
                $ligne .= " — RDV le {$item['jour_rdv']}" . (!empty($item['heure_rdv']) ? " à {$item['heure_rdv']}" : "");
            }
            $lignesDetails[] = $ligne;

            foreach (($item['variantes'] ?? []) as $var) {
                $lignesDetails[] = "   - " . ($var['nom'] ?? 'Variante') . " : " . ($var['libelle'] ?? '');
            }
            foreach (($item['options'] ?? []) as $opt) {
                $prixOpt = $opt['prix_total'] ?? $opt['supp_prix'] ?? 0;
                $lignesDetails[] = "   - Option : " . ($opt['nom'] ?? '') . " (+" . number_format($prixOpt, 0, ',', ' ') . " FCFA)";
            }
        }

        $lienFacture = url("/factures/{$facture->id}/imprimer");
        $texteWhatsapp = "Bonjour " . ($facture->client->prenom ?? 'Cliente') . ",\n\n"
            . "Voici le détail de votre facture *{$facture->numero}* chez *Ifeyu Beauty* :\n"
            . implode("\n", $lignesDetails) . "\n\n"
            . "• *Total TTC :* " . number_format($facture->montant_total, 0, ',', ' ') . " FCFA\n"
            . "• *Déjà réglé :* " . number_format($facture->montant_paye, 0, ',', ' ') . " FCFA\n"
            . "• *Reste à payer :* " . number_format($facture->reste_a_payer, 0, ',', ' ') . " FCFA\n\n"
            . "Télécharger votre facture PDF : {$lienFacture}";

        $urlWhatsapp = $telWhatsapp
            ? "https://wa.me/{$telWhatsapp}?text=" . urlencode($texteWhatsapp)
            : "https://wa.me/?text=" . urlencode($texteWhatsapp);
    @endphp

    <!-- Barre d'actions -->
    <div class="max-w-2xl mx-auto mb-4 flex flex-wrap justify-between items-center gap-3 no-print">
        <button
            onclick="window.close()"
            class="px-4 py-2 rounded-xl bg-white border border-gray-300 text-gray-700 text-xs font-medium hover:bg-gray-50"
        >
            &larr; Fermer
        </button>

        <div class="flex flex-wrap gap-3">
            <a
                href="{{ $urlWhatsapp }}"
                target="_blank"
                class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700 shadow-sm"
            >
                Envoyer par WhatsApp
            </a>
            <button
                onclick="window.print()"
                class="px-4 py-2 rounded-xl bg-[#7A182D] text-white text-sm font-semibold hover:bg-[#5E1122] shadow-sm"
            >
                Télécharger PDF / Imprimer
            </button>
        </div>
    </div>

    <!-- Feuille de Facture -->
    <div class="invoice-sheet max-w-2xl mx-auto bg-white p-8 rounded-2xl shadow-md border border-gray-200 space-y-6">
        <!-- En-tête Institut -->
        <div class="flex flex-col sm:flex-row justify-between items-start gap-4 border-b border-gray-200 pb-6">
            <div>
                <h1 class="text-2xl font-bold text-[#7A182D]">Ifeyu Beauty</h1>
                <p class="text-xs text-gray-500 mt-1">Institut de Beauté & Soins • Douala, Cameroun</p>
                <p class="text-xs text-gray-500">Tél / WhatsApp : 699 81 49 92</p>
            </div>
            <div class="sm:text-right">
                <span class="text-xs uppercase tracking-wider text-gray-400">Facture</span>
                <p class="text-lg font-bold text-gray-900">{{ $facture->numero }}</p>
                <p class="text-xs text-gray-500">Date : {{ \Carbon\Carbon::parse($facture->date)->format('d/m/Y') }}</p>
                <span class="inline-block mt-2 px-3 py-0.5 rounded-full text-xs font-bold uppercase
                    {{ $facture->statut === 'soldee' ? 'bg-emerald-100 text-emerald-700' : ($facture->statut === 'partielle' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-700') }}">
                    {{ $facture->statut === 'impayee' ? 'Impayée (À régler au salon)' : ($facture->statut === 'partielle' ? 'Acompte versé' : 'Soldée') }}
                </span>
            </div>
        </div>

        <!-- Informations Cliente -->
        <div class="bg-[#FAF7F8] p-4 rounded-xl border border-gray-100 text-sm flex flex-col sm:flex-row justify-between gap-2">
            <div>
                <p class="text-[11px] text-gray-400 uppercase font-semibold tracking-wider">Cliente</p>
                <p class="font-bold text-gray-900 text-base">{{ $clientNom ?: 'Cliente non renseignée' }}</p>
                @if($clientTel)
                    <p class="text-xs text-gray-600 mt-0.5">Téléphone : {{ $clientTel }}</p>
                @endif
            </div>
            <div class="sm:text-right text-xs text-gray-500">
                <p>Référence interne : <span class="font-mono text-gray-700">{{ substr($facture->id, 0, 8) }}</span></p>
            </div>
        </div>

        <!-- Tableau détaillé des prestations, variantes et options -->
        <table class="w-full text-sm border-collapse">
            <thead>
                <tr class="border-b-2 border-gray-200 text-left text-xs uppercase text-gray-500">
                    <th class="py-2.5">Prestation & Détails</th>
                    <th class="py-2.5 text-right">Montant</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($prestationsList as $item)
                <tr>
                    <td class="py-4 space-y-1.5">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-gray-900 text-base">{{ $item['libelle'] ?? 'Prestation' }}</span>
                            @if(!empty($item['categorie']))
                                <span class="px-2 py-0.5 rounded bg-pink-50 text-[#7A182D] text-[11px] font-medium">
                                    {{ $item['categorie'] }}
                                </span>
                            @endif
                        </div>

                        <p class="text-xs text-gray-600">
                            Praticienne : <strong>{{ $item['praticienne'] ?? 'Non assignée' }}</strong>
                            @if(!empty($item['jour_rdv']))
                                • Rendez-vous le <strong>{{ \Carbon\Carbon::parse($item['jour_rdv'])->format('d/m/Y') }}</strong>
                                @if(!empty($item['heure_rdv']))
                                    à <strong>{{ $item['heure_rdv'] }}</strong>
                                @endif
                            @endif
                            @if(!empty($item['duree']))
                                • Durée : {{ $item['duree'] }} min
                            @endif
                        </p>

                        @if(isset($item['prix_base']))
                            <p class="text-xs text-gray-500">
                                • Tarif de base du soin : {{ number_format($item['prix_base'], 0, ',', ' ') }} FCFA
                            </p>
                        @endif

                        @foreach(($item['variantes'] ?? []) as $var)
                            <p class="text-xs text-gray-600">
                                • {{ $var['nom'] ?? 'Variante' }} : <strong>{{ $var['libelle'] ?? '' }}</strong>
                                @if(($var['supp_prix'] ?? 0) > 0)
                                    (+{{ number_format($var['supp_prix'], 0, ',', ' ') }} FCFA)
                                @endif
                            </p>
                        @endforeach

                        @foreach(($item['options'] ?? []) as $opt)
                            @php
                                $prixOptionLigne = $opt['prix_total']
                                    ?? ((($opt['lier_stock'] ?? false) && isset($opt['produit']['prix_vente']))
                                        ? ($opt['produit']['prix_vente'] * ($opt['quantite_stock'] ?? 1)) + ($opt['supp_prix'] ?? 0)
                                        : ($opt['supp_prix'] ?? 0));
                            @endphp
                            <p class="text-xs text-[#7A182D]">
                                • Option : <strong>{{ $opt['nom'] ?? 'Option' }}</strong>
                                (+{{ number_format($prixOptionLigne, 0, ',', ' ') }} FCFA)
                            </p>
                        @endforeach
                    </td>
                    <td class="py-4 text-right font-bold text-gray-900 align-top whitespace-nowrap">
                        {{ number_format($item['prix_final'] ?? $facture->montant_total, 0, ',', ' ') }} FCFA
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="2" class="py-4 text-center text-gray-400 text-xs">
                        Aucun détail de prestation enregistré sur cette facture.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        <!-- Récapitulatif Financier -->
        <div class="border-t-2 border-gray-200 pt-4 space-y-2 text-sm">
            <div class="flex justify-between text-gray-600">
                <span>Sous-total :</span>
                <span>{{ number_format($facture->sous_total, 0, ',', ' ') }} FCFA</span>
            </div>
            @if($facture->remise > 0)
            <div class="flex justify-between text-emerald-600">
                <span>Remise accordée :</span>
                <span>-{{ number_format($facture->remise, 0, ',', ' ') }} FCFA</span>
            </div>
            @endif
            <div class="flex justify-between text-base font-bold text-gray-900 pt-2 border-t border-gray-100">
                <span>Total à payer :</span>
                <span>{{ number_format($facture->montant_total, 0, ',', ' ') }} FCFA</span>
            </div>
            <div class="flex justify-between text-emerald-700 font-medium">
                <span>Montant déjà réglé :</span>
                <span>{{ number_format($facture->montant_paye, 0, ',', ' ') }} FCFA</span>
            </div>
            <div class="flex justify-between text-base font-bold text-[#7A182D] pt-1">
                <span>Reste à payer :</span>
                <span>{{ number_format($facture->reste_a_payer, 0, ',', ' ') }} FCFA</span>
            </div>
        </div>

        <!-- Règlements enregistrés -->
        @if($facture->paiements->count() > 0)
        <div class="border-t border-gray-200 pt-4">
            <p class="text-xs font-bold uppercase text-gray-500 mb-2">Règlements encaissés</p>
            @foreach($facture->paiements as $p)
                <div class="text-xs flex justify-between text-gray-600 py-1">
                    <span>Reçu {{ $p->reference_recu }} ({{ strtoupper($p->mode_paiement) }}) • {{ $p->date_paiement->format('d/m/Y H:i') }}</span>
                    <strong>{{ number_format($p->montant, 0, ',', ' ') }} FCFA</strong>
                </div>
            @endforeach
        </div>
        @endif

        <div class="border-t border-gray-100 pt-4 text-center text-[11px] text-gray-400">
            Merci de votre confiance — Ifeyu Beauty • Douala
        </div>
    </div>
</body>
</html>