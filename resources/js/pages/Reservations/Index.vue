<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, usePage, router, usePoll } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const props = defineProps({
  clients: { type: Array, default: () => [] },
  categories: { type: Array, default: () => [] },
  prestations: { type: Array, default: () => [] },
  praticiennes: { type: Array, default: () => [] },
  creneaux: { type: Array, default: () => [] },
  factures: { type: Array, default: () => [] },
});

const page = usePage();

// Synchronisation automatique en arrière-plan toutes les 5 secondes
usePoll(5000, {
  only: ['creneaux', 'factures', 'praticiennes', 'clients'],
});

// --- ÉTAPE 1 : CLIENTE (Recherche + Création rapide) ---
const rechercheClient = ref('');
const selectedClientId = ref('');
const showNewClientModal = ref(false);

const clientsFiltres = computed(() => {
  const q = rechercheClient.value.trim().toLowerCase();
  if (!q) return props.clients;
  return props.clients.filter(
    (c) =>
      c.nom.toLowerCase().includes(q) ||
      c.prenom.toLowerCase().includes(q) ||
      (c.telephone && c.telephone.includes(q))
  );
});

const clientSelectionne = computed(() =>
  props.clients.find((c) => c.id === selectedClientId.value) || null
);

const totalCreancesClient = computed(() => {
  if (!clientSelectionne.value?.creances?.length) return 0;
  return clientSelectionne.value.creances.reduce((acc, cr) => acc + Number(cr.montant_restant), 0);
});

const newClientForm = useForm({
  prenom: '',
  nom: '',
  telephone: '',
  email: '',
});

const submitNewClient = () => {
  newClientForm.post('/admin/reservations/clients', {
    preserveScroll: true,
    onSuccess: () => {
      showNewClientModal.value = false;
      if (page.props.flash?.new_client_id) {
        selectedClientId.value = page.props.flash.new_client_id;
      }
      newClientForm.reset();
    },
  });
};

// --- ÉTAPE 2 : CONFIGURATION PRESTATION ---
const selectedCategorieId = ref('');
const selectedPrestationId = ref('');
const variantesSelectionnees = ref({});
const optionIdsSelectionnees = ref([]);
const remise = ref(0);

const prixOption = (opt) => {
  let coutProduit = 0;
  if (opt.lier_stock && opt.produit) {
    coutProduit = Number(opt.produit.prix_vente || 0) * Number(opt.quantite_stock || 1);
  }
  return coutProduit + Number(opt.supp_prix || 0);
};

const estOptionDisponible = (opt) => {
  if (!opt.lier_stock || !opt.produit) return true;
  return Number(opt.produit.stock || 0) >= Number(opt.quantite_stock || 1);
};

const prestationsFiltrees = computed(() => {
  if (!selectedCategorieId.value) return props.prestations;
  return props.prestations.filter((p) => p.categorie_id === selectedCategorieId.value);
});

const prestationSelectionnee = computed(() =>
  props.prestations.find((p) => p.id === selectedPrestationId.value) || null
);

watch(selectedPrestationId, () => {
  variantesSelectionnees.value = {};
  optionIdsSelectionnees.value = [];
  remise.value = 0;
  selectedPraticienneId.value = '';

  if (prestationSelectionnee.value?.variantes) {
    prestationSelectionnee.value.variantes.forEach((groupe) => {
      if (groupe.valeurs?.length) {
        variantesSelectionnees.value[groupe.id] = {
          nom: groupe.nom,
          ...groupe.valeurs[0],
        };
      }
    });
  }
});

const sousTotalCalcule = computed(() => {
  if (!prestationSelectionnee.value) return 0;
  let total = Number(prestationSelectionnee.value.prix || 0);

  Object.values(variantesSelectionnees.value).forEach((v) => {
    total += Number(v?.supp_prix || 0);
  });

  (prestationSelectionnee.value.options || []).forEach((opt) => {
    if (optionIdsSelectionnees.value.includes(opt.id)) {
      total += prixOption(opt);
    }
  });

  return total;
});

const prixFinalCalcule = computed(() => Math.max(0, sousTotalCalcule.value - Number(remise.value || 0)));

const dureeTotaleCalculee = computed(() => {
  if (!prestationSelectionnee.value) return 0;
  let duree = Number(prestationSelectionnee.value.duree || 0);

  Object.values(variantesSelectionnees.value).forEach((v) => {
    duree += Number(v?.supp_duree || 0);
  });

  (prestationSelectionnee.value.options || []).forEach((opt) => {
    if (optionIdsSelectionnees.value.includes(opt.id)) {
      duree += Number(opt.supp_duree || 0);
    }
  });

  return duree;
});

// --- ÉTAPE 3 : PLANIFICATION & FILTRAGE PRATICIENNES ---
const jourRdv = ref(new Date().toISOString().slice(0, 10));
const heureDebutRdv = ref('09:00');
const selectedPraticienneId = ref('');

const timeToMinutes = (hhmm) => {
  const [h, m] = hhmm.split(':').map(Number);
  return h * 60 + m;
};

const praticiennesEligibles = computed(() => {
  if (!prestationSelectionnee.value) return [];
  const catId = prestationSelectionnee.value.categorie_id;
  const debutMin = timeToMinutes(heureDebutRdv.value || '09:00');
  const finMin = debutMin + dureeTotaleCalculee.value;

  return props.praticiennes
    .filter((p) => (p.categories || []).some((c) => c.id === catId))
    .map((p) => {
      const conflit = (p.creneaux || []).some((c) => {
        if (c.jour !== jourRdv.value) return false;
        const cDebut = timeToMinutes(c.heure_debut.slice(0, 5));
        const cFin = cDebut + Number(c.duree);
        return debutMin < cFin && finMin > cDebut;
      });
      return { ...p, disponible: !conflit };
    });
});

// Dé-sélection automatique si la praticienne est réservée entre-temps
watch(
  praticiennesEligibles,
  (liste) => {
    if (selectedPraticienneId.value) {
      const prat = liste.find((p) => p.id === selectedPraticienneId.value);
      if (!prat || !prat.disponible) {
        selectedPraticienneId.value = '';
      }
    }
  },
  { deep: true }
);

// --- ÉTAPE 4 : CONFIRMATION AFFECTATION ---
const reservationForm = useForm({
  client_id: '',
  praticienne_id: '',
  prestation_id: '',
  jour: '',
  heure_debut: '',
  variantes_choisies: [],
  option_ids: [],
  remise: 0,
});

const factureActive = ref(null);
const dernierRecu = ref(null);

const confirmerRendezVous = () => {
  reservationForm.client_id = selectedClientId.value;
  reservationForm.praticienne_id = selectedPraticienneId.value;
  reservationForm.prestation_id = selectedPrestationId.value;
  reservationForm.jour = jourRdv.value;
  reservationForm.heure_debut = heureDebutRdv.value;
  reservationForm.variantes_choisies = Object.values(variantesSelectionnees.value);
  reservationForm.option_ids = optionIdsSelectionnees.value;
  reservationForm.remise = Number(remise.value || 0);

  reservationForm.post('/admin/reservations/confirmer', {
    preserveScroll: true,
    onSuccess: () => {
      if (page.props.flash?.facture_active) {
        factureActive.value = page.props.flash.facture_active;
        caisseForm.montant_verse = factureActive.value.reste_a_payer;
        caisseForm.ouvrir_creance = false;
      }
      router.reload({ only: ['creneaux', 'factures', 'praticiennes'] });
    },
  });
};

// --- ÉTAPE 5 : CAISSE (PAIEMENT / ACOMPTE / CRÉANCE / REÇU) ---
const caisseForm = useForm({
  montant_verse: 0,
  mode_paiement: 'especes',
  reference_transaction: '',
  ouvrir_creance: false,
  date_echeance: '',
});

const resteApresVersement = computed(() => {
  if (!factureActive.value) return 0;
  return Math.max(0, Number(factureActive.value.reste_a_payer) - Number(caisseForm.montant_verse || 0));
});

const validerEncaissement = () => {
  if (!factureActive.value) return;

  if (resteApresVersement.value > 0) {
    caisseForm.ouvrir_creance = true;
  }

  caisseForm.post(`/admin/reservations/factures/${factureActive.value.id}/encaisser`, {
    preserveScroll: true,
    onSuccess: () => {
      if (page.props.flash?.facture_active) {
        factureActive.value = page.props.flash.facture_active;
      }
      if (page.props.flash?.dernier_recu) {
        dernierRecu.value = page.props.flash.dernier_recu;
      }
      router.reload({ only: ['creneaux', 'factures', 'clients'] });
    },
  });
};

// --- LISTE & FILTRE DES RÉSERVATIONS ---
const filtreDatePlanning = ref('');

const creneauxFiltres = computed(() => {
  const q = rechercheClient.value.trim().toLowerCase();
  return props.creneaux.filter((cr) => {
    const matchDate = !filtreDatePlanning.value || cr.jour === filtreDatePlanning.value;
    const matchText =
      !q ||
      cr.client?.nom?.toLowerCase().includes(q) ||
      cr.client?.prenom?.toLowerCase().includes(q) ||
      cr.client?.telephone?.includes(q) ||
      cr.praticienne?.prenom?.toLowerCase().includes(q) ||
      cr.prestation?.libelle?.toLowerCase().includes(q);
    return matchDate && matchText;
  });
});

// Associer un créneau uniquement à SA propre facture
const trouverFactureDuCreneau = (creneau) => {
  return (
    props.factures.find(
      (f) =>
        f.client_id === creneau.client_id &&
        (f.prestations || []).some((p) => p.creneau_id === creneau.id)
    ) ||
    props.factures.find(
      (f) =>
        f.client_id === creneau.client_id &&
        (f.prestations || []).some(
          (p) =>
            p.prestation_id === creneau.prestation_id &&
            p.jour_rdv === creneau.jour &&
            p.heure_rdv === creneau.heure_debut?.slice(0, 5)
        )
    ) ||
    null
  );
};

const ouvrirFactureEnCaisse = (facture) => {
  if (!facture) return;
  factureActive.value = facture;
  dernierRecu.value = null;
  caisseForm.montant_verse = Number(facture.reste_a_payer || 0);
  caisseForm.ouvrir_creance = false;
  window.scrollTo({ top: 0, behavior: 'smooth' });
};

const genererFactureDepuisCreneau = (creneauId) => {
  router.post(
    `/admin/reservations/creneaux/${creneauId}/facturer`,
    {},
    {
      preserveScroll: true,
      onSuccess: () => {
        if (page.props.flash?.facture_active) {
          ouvrirFactureEnCaisse(page.props.flash.facture_active);
        }
        router.reload({ only: ['creneaux', 'factures'] });
      },
    }
  );
};

const annulerReservation = (creneau) => {
  if (!confirm('Voulez-vous vraiment annuler cette réservation et libérer le créneau ?')) {
    return;
  }

  const factureLiee = trouverFactureDuCreneau(creneau);

  router.delete(`/admin/reservations/creneaux/${creneau.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      if (factureLiee && factureActive.value?.id === factureLiee.id) {
        factureActive.value = null;
        dernierRecu.value = null;
      }
      if (page.props.flash?.whatsapp_annulation) {
        window.open(page.props.flash.whatsapp_annulation, '_blank');
      }
      router.reload({ only: ['creneaux', 'factures', 'praticiennes', 'clients'] });
    },
  });
};

const badgeStatutClass = (statut) => {
  if (statut === 'soldee') return 'bg-emerald-100 text-emerald-700';
  if (statut === 'partielle') return 'bg-amber-100 text-amber-800';
  return 'bg-red-100 text-red-700';
};

const formatFcfa = (val) => `${Number(val || 0).toLocaleString('fr-FR')} FCFA`;
</script>

<template>
  <AdminLayout
    search-placeholder="Rechercher une cliente, praticienne ou prestation..."
    @search="rechercheClient = $event"
  >
    <div class="space-y-8">
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-xl font-bold text-gray-900">Nouvelle Réservation & Caisse</h1>
          <p class="text-sm text-gray-500">Enregistrez un rendez-vous, suivez le planning et gérez les encaissements.</p>
        </div>
      </div>

      <!-- Flash messages -->
      <div v-if="$page.props.flash?.success" class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
        {{ $page.props.flash.success }}
      </div>

      <div v-if="$page.props.errors?.annulation" class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm">
        {{ $page.props.errors.annulation }}
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- COLONNE GAUCHE (2/3) : PARCOURS DE RÉSERVATION ADMIN -->
        <div class="lg:col-span-2 space-y-6">
          <!-- ÉTAPE 1 : IDENTIFICATION CLIENTE -->
          <section class="bg-white p-6 rounded-2xl border border-gray-200/80 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
              <h2 class="text-base font-bold text-gray-900">1. Sélection de la cliente</h2>
              <button
                type="button"
                @click="showNewClientModal = true"
                class="text-xs font-medium px-3.5 py-2 rounded-xl bg-[#7A182D] text-white hover:bg-[#5E1122] transition"
              >
                + Nouvelle cliente
              </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <input
                v-model="rechercheClient"
                type="text"
                placeholder="Filtrer par nom ou téléphone..."
                class="rounded-xl border-gray-300 text-sm focus:border-[#7A182D] focus:ring-[#7A182D]"
              />
              <select v-model="selectedClientId" class="rounded-xl border-gray-300 text-sm focus:border-[#7A182D] focus:ring-[#7A182D]">
                <option value="">-- Choisir une cliente --</option>
                <option v-for="c in clientsFiltres" :key="c.id" :value="c.id">
                  {{ c.prenom }} {{ c.nom }} ({{ c.telephone }})
                </option>
              </select>
            </div>

            <div
              v-if="totalCreancesClient > 0"
              class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center justify-between"
            >
              <span>Cette cliente a une créance en cours :</span>
              <strong class="text-sm">{{ formatFcfa(totalCreancesClient) }}</strong>
            </div>
          </section>

          <!-- ÉTAPE 2 : CONFIGURATION DE LA PRESTATION -->
          <section class="bg-white p-6 rounded-2xl border border-gray-200/80 shadow-sm space-y-4">
            <h2 class="text-base font-bold text-gray-900">2. Choix et paramétrage du soin</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Catégorie</label>
                <select v-model="selectedCategorieId" class="w-full rounded-xl border-gray-300 text-sm">
                  <option value="">Toutes les catégories</option>
                  <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.libelle }}</option>
                </select>
              </div>

              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Prestation *</label>
                <select v-model="selectedPrestationId" class="w-full rounded-xl border-gray-300 text-sm">
                  <option value="">-- Sélectionner une prestation --</option>
                  <option v-for="p in prestationsFiltrees" :key="p.id" :value="p.id">
                    {{ p.libelle }} ({{ formatFcfa(p.prix) }} • {{ p.duree }} min)
                  </option>
                </select>
              </div>
            </div>

            <!-- Variantes dynamiques -->
            <div v-if="prestationSelectionnee?.variantes?.length" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
              <div v-for="groupe in prestationSelectionnee.variantes" :key="groupe.id">
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ groupe.nom }}</label>
                <select
                  v-model="variantesSelectionnees[groupe.id]"
                  class="w-full rounded-xl border-gray-300 text-sm"
                >
                  <option
                    v-for="(val, idx) in groupe.valeurs"
                    :key="idx"
                    :value="{ nom: groupe.nom, ...val }"
                  >
                    {{ val.libelle }} (+{{ formatFcfa(val.supp_prix) }} / +{{ val.supp_duree }} min)
                  </option>
                </select>
              </div>
            </div>

            <!-- Options supplémentaires -->
            <div v-if="prestationSelectionnee?.options?.length" class="pt-2 space-y-2">
              <p class="text-xs font-medium text-gray-600">Options supplémentaires</p>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <label
                  v-for="opt in prestationSelectionnee.options"
                  :key="opt.id"
                  :class="
                    estOptionDisponible(opt)
                      ? 'border-gray-200 hover:bg-[#FAF7F8] cursor-pointer'
                      : 'border-red-200 bg-red-50/40 opacity-70 cursor-not-allowed'
                  "
                  class="flex items-center justify-between p-2.5 rounded-xl border text-xs"
                >
                  <div class="flex items-center space-x-2">
                    <input
                      type="checkbox"
                      :value="opt.id"
                      v-model="optionIdsSelectionnees"
                      :disabled="!estOptionDisponible(opt)"
                      class="rounded border-gray-300 text-[#7A182D] focus:ring-[#7A182D]"
                    />
                    <div>
                      <span class="font-medium text-gray-800 block">{{ opt.nom }}</span>
                      <span v-if="opt.lier_stock && opt.produit" class="text-[10px]" :class="estOptionDisponible(opt) ? 'text-gray-500' : 'text-red-600 font-semibold'">
                        Stock : {{ opt.produit.stock }} (conso : {{ opt.quantite_stock ?? 1 }})
                      </span>
                    </div>
                  </div>
                  <span class="text-gray-700 font-semibold">
                    +{{ formatFcfa(prixOption(opt)) }}
                    <span v-if="opt.supp_duree > 0" class="text-gray-400 font-normal">• +{{ opt.supp_duree }}m</span>
                  </span>
                </label>
              </div>
            </div>

            <!-- Remise Admin -->
            <div v-if="prestationSelectionnee" class="pt-2 flex items-center justify-end gap-3">
              <label class="text-xs text-gray-600">Remise exceptionnelle (FCFA) :</label>
              <input
                v-model.number="remise"
                type="number"
                min="0"
                :max="sousTotalCalcule"
                class="w-36 rounded-xl border-gray-300 text-sm text-right"
              />
            </div>
          </section>

          <!-- ÉTAPE 3 : PLANIFICATION & AFFECTATION PRATICIENNE -->
          <section class="bg-white p-6 rounded-2xl border border-gray-200/80 shadow-sm space-y-4">
            <h2 class="text-base font-bold text-gray-900">3. Créneau & Praticienne habilitée</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Date du rendez-vous *</label>
                <input v-model="jourRdv" type="date" class="w-full rounded-xl border-gray-300 text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Heure de début *</label>
                <input v-model="heureDebutRdv" type="time" class="w-full rounded-xl border-gray-300 text-sm" />
              </div>
            </div>

            <div v-if="prestationSelectionnee" class="space-y-2">
              <p class="text-xs font-medium text-gray-600">
                Praticiennes habilitées pour « {{ prestationSelectionnee.categorie?.libelle }} » :
              </p>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <button
                  v-for="prat in praticiennesEligibles"
                  :key="prat.id"
                  type="button"
                  :disabled="!prat.disponible"
                  @click="selectedPraticienneId = prat.id"
                  :class="[
                    selectedPraticienneId === prat.id
                      ? 'border-[#7A182D] bg-[#7A182D] text-white'
                      : prat.disponible
                        ? 'border-gray-200 bg-white text-gray-800 hover:border-[#7A182D]/50'
                        : 'border-gray-100 bg-gray-50 text-gray-400 cursor-not-allowed',
                  ]"
                  class="p-3 rounded-xl border text-left flex items-center justify-between transition"
                >
                  <div>
                    <div class="text-sm font-medium">{{ prat.prenom }} {{ prat.nom }}</div>
                    <div class="text-[11px] opacity-75">{{ prat.role }}</div>
                  </div>
                  <span
                    :class="prat.disponible ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'"
                    class="text-[11px] px-2 py-0.5 rounded-full font-medium"
                  >
                    {{ prat.disponible ? 'Disponible' : 'Occupée' }}
                  </span>
                </button>
              </div>
              <p v-if="praticiennesEligibles.length === 0" class="text-xs text-red-600">
                Aucune praticienne active n'est habilitée pour cette catégorie.
              </p>
            </div>
          </section>
        </div>

        <!-- COLONNE DROITE (1/3) : RÉCAPITULATIF & ENCAISSEMENT / CRÉANCE -->
        <div class="space-y-6">
          <div class="bg-white p-6 rounded-2xl border border-gray-200/80 shadow-sm space-y-4">
            <h3 class="text-base font-bold text-gray-900">Récapitulatif de la réservation</h3>

            <div class="text-sm space-y-2 border-y border-gray-100 py-4">
              <div class="flex justify-between">
                <span class="text-gray-500">Cliente :</span>
                <span class="font-medium text-gray-900">
                  {{ clientSelectionne ? `${clientSelectionne.prenom} ${clientSelectionne.nom}` : 'Non sélectionnée' }}
                </span>
              </div>
              <div class="flex justify-between">
                <span class="text-gray-500">Prestation :</span>
                <span class="font-medium text-gray-900">{{ prestationSelectionnee?.libelle || '-' }}</span>
              </div>
              <div class="flex justify-between">
                <span class="text-gray-500">Durée totale :</span>
                <span class="font-medium text-gray-900">{{ dureeTotaleCalculee }} min</span>
              </div>
              <div class="flex justify-between">
                <span class="text-gray-500">Sous-total :</span>
                <span>{{ formatFcfa(sousTotalCalcule) }}</span>
              </div>
              <div v-if="remise > 0" class="flex justify-between text-emerald-600">
                <span>Remise :</span>
                <span>-{{ formatFcfa(remise) }}</span>
              </div>
              <div class="flex justify-between text-base font-bold text-[#7A182D] pt-2 border-t border-gray-100">
                <span>Net à payer :</span>
                <span>{{ formatFcfa(prixFinalCalcule) }}</span>
              </div>
            </div>

            <p v-if="reservationForm.errors.heure_debut" class="text-xs text-red-600">
              {{ reservationForm.errors.heure_debut }}
            </p>
            <p v-if="reservationForm.errors.praticienne_id" class="text-xs text-red-600">
              {{ reservationForm.errors.praticienne_id }}
            </p>

            <button
              type="button"
              :disabled="!selectedClientId || !selectedPrestationId || !selectedPraticienneId || reservationForm.processing"
              @click="confirmerRendezVous"
              class="w-full py-3 px-4 rounded-xl bg-[#7A182D] text-white text-sm font-medium hover:bg-[#5E1122] disabled:opacity-40 transition shadow-sm"
            >
              Confirmer le créneau & Générer la facture
            </button>
          </div>

          <!-- MODULE D'ENCAISSEMENT & GÉNÉRATION REÇU / CRÉANCE -->
          <div v-if="factureActive" class="bg-white p-6 rounded-2xl border-2 border-[#7A182D] shadow-md space-y-4">
            <div class="flex items-center justify-between">
              <h3 class="text-base font-bold text-[#7A182D]">Caisse — {{ factureActive.numero }}</h3>
              <span
                :class="badgeStatutClass(factureActive.statut)"
                class="text-xs px-2.5 py-1 rounded-full font-semibold uppercase"
              >
                {{ factureActive.statut }}
              </span>
            </div>

            <div class="text-xs bg-[#FAF7F8] p-3 rounded-xl space-y-1">
              <div class="flex justify-between">
                <span>Total facture :</span>
                <strong>{{ formatFcfa(factureActive.montant_total) }}</strong>
              </div>
              <div class="flex justify-between">
                <span>Déjà réglé :</span>
                <span class="text-emerald-700 font-medium">{{ formatFcfa(factureActive.montant_paye) }}</span>
              </div>
              <div class="flex justify-between text-sm pt-1 border-t border-gray-200">
                <span>Reste à payer :</span>
                <strong class="text-red-600">{{ formatFcfa(factureActive.reste_a_payer) }}</strong>
              </div>
            </div>

            <form v-if="factureActive.reste_a_payer > 0" @submit.prevent="validerEncaissement" class="space-y-3">
              <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">
                  Montant versé maintenant (0 = paiement après soin)
                </label>
                <input
                  v-model.number="caisseForm.montant_verse"
                  type="number"
                  min="0"
                  :max="factureActive.reste_a_payer"
                  class="w-full rounded-xl border-gray-300 text-sm"
                />
              </div>

              <div v-if="caisseForm.montant_verse > 0" class="grid grid-cols-2 gap-2">
                <div>
                  <label class="block text-xs font-medium text-gray-700 mb-1">Mode</label>
                  <select v-model="caisseForm.mode_paiement" class="w-full rounded-xl border-gray-300 text-xs">
                    <option value="especes">Espèces</option>
                    <option value="orange_money">Orange Money</option>
                    <option value="mtn_momo">MTN MoMo</option>
                    <option value="carte">Carte bancaire</option>
                  </select>
                </div>
                <div>
                  <label class="block text-xs font-medium text-gray-700 mb-1">Réf. Transaction</label>
                  <input
                    v-model="caisseForm.reference_transaction"
                    type="text"
                    placeholder="Optionnel"
                    class="w-full rounded-xl border-gray-300 text-xs"
                  />
                </div>
              </div>

              <div v-if="resteApresVersement > 0" class="p-3 rounded-xl bg-amber-50 border border-amber-200 space-y-2">
                <div class="flex items-center justify-between text-xs text-amber-900">
                  <span>Solde restant (Créance) :</span>
                  <strong>{{ formatFcfa(resteApresVersement) }}</strong>
                </div>
                <div>
                  <label class="block text-[11px] text-amber-800 mb-1">Date d'échéance du solde :</label>
                  <input v-model="caisseForm.date_echeance" type="date" class="w-full rounded-lg border-amber-300 text-xs" />
                </div>
              </div>

              <button
                type="submit"
                :disabled="caisseForm.processing"
                class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700 transition"
              >
                {{
                  caisseForm.montant_verse == factureActive.reste_a_payer
                    ? 'Encaisser et générer le Reçu soldé'
                    : caisseForm.montant_verse > 0
                      ? 'Encaisser l’acompte (Reçu + Créance)'
                      : 'Valider en paiement différé'
                }}
              </button>
            </form>

            <!-- Aperçu du Reçu généré -->
            <div v-if="dernierRecu" class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs space-y-1">
              <p class="font-semibold text-emerald-900">Reçu émis : {{ dernierRecu.reference_recu }}</p>
              <p class="text-emerald-800">Montant encaissé : {{ formatFcfa(dernierRecu.montant) }} ({{ dernierRecu.mode_paiement }})</p>
            </div>

            <!-- Téléchargement PDF / Envoi WhatsApp -->
            <div class="pt-2 border-t border-gray-100 flex justify-end">
              <a
                :href="`/factures/${factureActive.id}/imprimer`"
                target="_blank"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-gray-900 hover:bg-black text-white text-xs font-medium transition"
              >
                Télécharger PDF / Envoyer WhatsApp
              </a>
            </div>
          </div>
        </div>
      </div>

      <!-- ===================================================================== -->
      <!-- SECTION PLANNING : LISTE DES RÉSERVATIONS (SITE VITRINE + SALON)      -->
      <!-- ===================================================================== -->
      <section class="bg-white rounded-2xl border border-gray-200/80 shadow-sm overflow-hidden">
        <div class="px-6 py-5 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h2 class="text-lg font-bold text-gray-900">
              Planning des réservations ({{ creneauxFiltres.length }})
            </h2>
            <p class="text-xs text-gray-500 mt-0.5">
              Rendez-vous enregistrés depuis le site vitrine ou à l'accueil du salon.
            </p>
          </div>

          <div class="flex items-center gap-2">
            <input
              v-model="filtreDatePlanning"
              type="date"
              class="rounded-xl border-gray-300 text-xs focus:border-[#7A182D] focus:ring-[#7A182D]"
            />
            <button
              v-if="filtreDatePlanning"
              type="button"
              @click="filtreDatePlanning = ''"
              class="px-3 py-1.5 rounded-xl border border-gray-300 text-xs text-gray-600 hover:bg-gray-50"
            >
              Toutes les dates
            </button>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-[#FAF7F8] text-gray-600 uppercase text-xs font-semibold">
              <tr>
                <th class="px-6 py-3.5 text-left">Date & Heure</th>
                <th class="px-6 py-3.5 text-left">Cliente</th>
                <th class="px-6 py-3.5 text-left">Prestation & Options</th>
                <th class="px-6 py-3.5 text-left">Praticienne</th>
                <th class="px-6 py-3.5 text-left">Règlement</th>
                <th class="px-6 py-3.5 text-right">Facture, Caisse & Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white">
              <tr v-for="cr in creneauxFiltres" :key="cr.id" class="hover:bg-[#FAF7F8]/60">
                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="font-semibold text-gray-900">{{ cr.jour }}</div>
                  <div class="text-xs text-[#7A182D] font-medium">
                    {{ cr.heure_debut?.slice(0, 5) }} ({{ cr.duree }} min)
                  </div>
                </td>

                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="font-medium text-gray-900">
                    {{ cr.client ? `${cr.client.prenom} ${cr.client.nom}` : 'Cliente supprimée' }}
                  </div>
                  <div class="text-xs text-gray-500">{{ cr.client?.telephone }}</div>
                </td>

                <td class="px-6 py-4">
                  <div class="font-medium text-gray-900">{{ cr.prestation?.libelle || 'Prestation' }}</div>
                  <div v-if="cr.variantes_choisies?.length" class="text-xs text-gray-500">
                    Variantes : {{ cr.variantes_choisies.map((v) => `${v.nom}: ${v.libelle}`).join(', ') }}
                  </div>
                  <div v-if="cr.options_choisies?.length" class="flex flex-wrap gap-1 mt-1">
                    <span
                      v-for="opt in cr.options_choisies"
                      :key="opt.id"
                      class="px-2 py-0.5 rounded bg-[#7A182D]/10 text-[#7A182D] text-[11px]"
                    >
                      + {{ opt.nom }}
                    </span>
                  </div>
                </td>

                <td class="px-6 py-4 whitespace-nowrap text-gray-700">
                  {{ cr.praticienne ? `${cr.praticienne.prenom} ${cr.praticienne.nom}` : '-' }}
                </td>

                <td class="px-6 py-4 whitespace-nowrap">
                  <template v-if="trouverFactureDuCreneau(cr)">
                    <span
                      :class="badgeStatutClass(trouverFactureDuCreneau(cr).statut)"
                      class="px-2.5 py-1 rounded-full text-xs font-semibold uppercase"
                    >
                      {{ trouverFactureDuCreneau(cr).statut }}
                    </span>
                    <div
                      v-if="Number(trouverFactureDuCreneau(cr).reste_a_payer) > 0"
                      class="text-[11px] text-red-600 font-medium mt-1"
                    >
                      Reste : {{ formatFcfa(trouverFactureDuCreneau(cr).reste_a_payer) }}
                    </div>
                  </template>
                  <span v-else class="px-2.5 py-1 rounded-full bg-gray-100 text-gray-600 text-xs font-medium">
                    Non facturé
                  </span>
                </td>

                <td class="px-6 py-4 whitespace-nowrap text-right space-x-2">
                  <template v-if="trouverFactureDuCreneau(cr)">
                    <a
                      :href="`/factures/${trouverFactureDuCreneau(cr).id}/imprimer`"
                      target="_blank"
                      class="inline-block px-3 py-1.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-100 text-xs font-medium transition"
                    >
                      PDF / WhatsApp
                    </a>
                    <button
                      type="button"
                      @click="ouvrirFactureEnCaisse(trouverFactureDuCreneau(cr))"
                      class="px-3 py-1.5 rounded-lg border border-[#7A182D]/30 text-[#7A182D] hover:bg-[#7A182D] hover:text-white text-xs font-medium transition"
                    >
                      {{
                        Number(trouverFactureDuCreneau(cr).reste_a_payer) > 0
                          ? 'Encaisser'
                          : 'Détails'
                      }}
                    </button>
                  </template>

                  <button
                    v-else
                    type="button"
                    @click="genererFactureDepuisCreneau(cr.id)"
                    class="px-3 py-1.5 rounded-lg bg-[#7A182D] hover:bg-[#5E1122] text-white text-xs font-medium transition"
                  >
                    Générer facture
                  </button>

                  <button
                    v-if="!trouverFactureDuCreneau(cr) || Number(trouverFactureDuCreneau(cr).montant_paye) === 0"
                    type="button"
                    @click="annulerReservation(cr)"
                    class="px-3 py-1.5 rounded-lg border border-red-200 text-red-600 hover:bg-red-600 hover:text-white text-xs font-medium transition"
                  >
                    Annuler
                  </button>
                </td>
              </tr>

              <tr v-if="creneauxFiltres.length === 0">
                <td colspan="6" class="px-6 py-10 text-center text-gray-400">
                  Aucune réservation programmée pour le moment.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>

    <!-- MODALE CRÉATION RAPIDE CLIENTE -->
    <div v-if="showNewClientModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-[#7A182D] text-white flex items-center justify-between">
          <h3 class="text-base font-semibold">Nouvelle fiche cliente</h3>
          <button @click="showNewClientModal = false" class="text-white/80 hover:text-white text-xl">&times;</button>
        </div>

        <form @submit.prevent="submitNewClient" class="p-6 space-y-3">
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1">Prénom *</label>
            <input v-model="newClientForm.prenom" type="text" class="w-full rounded-xl border-gray-300 text-sm" required />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1">Nom *</label>
            <input v-model="newClientForm.nom" type="text" class="w-full rounded-xl border-gray-300 text-sm" required />
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1">Téléphone *</label>
            <input v-model="newClientForm.telephone" type="text" class="w-full rounded-xl border-gray-300 text-sm" required />
            <p v-if="newClientForm.errors.telephone" class="text-xs text-red-600 mt-1">{{ newClientForm.errors.telephone }}</p>
          </div>

          <div class="pt-3 flex justify-end gap-2">
            <button type="button" @click="showNewClientModal = false" class="px-4 py-2 rounded-lg border text-sm">
              Annuler
            </button>
            <button type="submit" :disabled="newClientForm.processing" class="px-5 py-2 rounded-lg bg-[#7A182D] text-white text-sm font-medium hover:bg-[#5E1122]">
              Créer et sélectionner
            </button>
          </div>
        </form>
      </div>
    </div>
  </AdminLayout>
</template>