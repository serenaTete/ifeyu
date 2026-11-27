<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, usePage, router, usePoll } from '@inertiajs/vue3';

const props = defineProps({
  categories: { type: Array, default: () => [] },
  prestations: { type: Array, default: () => [] },
  praticiennes: { type: Array, default: () => [] },
});

const page = usePage();

// Synchronisation en temps réel des disponibilités des praticiennes et des stocks (toutes les 5s)
usePoll(5000, {
  only: ['praticiennes', 'prestations'],
});

// --- ÉTATS DE NAVIGATION & BARRE DE RÉSERVATION RAPIDE (HERO) ---
const activeCategorieId = ref('');
const quickPrestationId = ref('');
const quickPraticienneId = ref('');
const quickJour = ref(new Date().toISOString().slice(0, 10));
const quickHeure = ref('10:00');

const showBookingModal = ref(false);
const confirmationData = computed(() => page.props.flash?.confirmation_vitrine || null);

const prestationsVitrine = computed(() => {
  if (!activeCategorieId.value) return props.prestations;
  return props.prestations.filter((p) => p.categorie_id === activeCategorieId.value);
});

// --- CONFIGURATION DU SOIN DANS LA MODALE CLIENTE ---
const selectedPrestation = computed(() =>
  props.prestations.find((p) => p.id === quickPrestationId.value) || null
);

const variantesChoisies = ref({});
const optionIdsChoisies = ref([]);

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

watch(quickPrestationId, () => {
  variantesChoisies.value = {};
  optionIdsChoisies.value = [];

  if (selectedPrestation.value?.variantes) {
    selectedPrestation.value.variantes.forEach((grp) => {
      if (grp.valeurs?.length) {
        variantesChoisies.value[grp.id] = { nom: grp.nom, ...grp.valeurs[0] };
      }
    });
  }
});

const prixTotal = computed(() => {
  if (!selectedPrestation.value) return 0;
  let total = Number(selectedPrestation.value.prix || 0);

  Object.values(variantesChoisies.value).forEach((v) => {
    total += Number(v?.supp_prix || 0);
  });

  (selectedPrestation.value.options || []).forEach((opt) => {
    if (optionIdsChoisies.value.includes(opt.id)) {
      total += prixOption(opt);
    }
  });

  return total;
});

const dureeTotale = computed(() => {
  if (!selectedPrestation.value) return 0;
  let duree = Number(selectedPrestation.value.duree || 0);

  Object.values(variantesChoisies.value).forEach((v) => {
    duree += Number(v?.supp_duree || 0);
  });

  (selectedPrestation.value.options || []).forEach((opt) => {
    if (optionIdsChoisies.value.includes(opt.id)) {
      duree += Number(opt.supp_duree || 0);
    }
  });

  return duree;
});

const timeToMinutes = (hhmm) => {
  const [h, m] = (hhmm || '10:00').split(':').map(Number);
  return h * 60 + m;
};

const praticiennesDisponibles = computed(() => {
  if (!selectedPrestation.value) return [];
  const catId = selectedPrestation.value.categorie_id;
  const debut = timeToMinutes(quickHeure.value);
  const fin = debut + dureeTotale.value;

  return props.praticiennes
    .filter((p) => (p.categories || []).some((c) => c.id === catId))
    .filter((p) => {
      return !(p.creneaux || []).some((c) => {
        if (c.jour !== quickJour.value) return false;
        const cDebut = timeToMinutes(c.heure_debut.slice(0, 5));
        const cFin = cDebut + Number(c.duree);
        return debut < cFin && fin > cDebut;
      });
    });
});

// Réinitialise la praticienne si elle est réservée par une autre personne en direct
watch(
  praticiennesDisponibles,
  (liste) => {
    if (quickPraticienneId.value) {
      const encoreDispo = liste.some((p) => p.id === quickPraticienneId.value);
      if (!encoreDispo) {
        quickPraticienneId.value = '';
      }
    }
  },
  { deep: true }
);

const ouvrirReservation = (prestationId = '') => {
  if (prestationId) {
    quickPrestationId.value = prestationId;
  } else if (!quickPrestationId.value && props.prestations.length > 0) {
    quickPrestationId.value = props.prestations[0].id;
  }
  bookingForm.clearErrors();
  showBookingModal.value = true;
};

// --- FORMULAIRE CLIENTE ---
const bookingForm = useForm({
  prenom: '',
  nom: '',
  telephone: '',
  prestation_id: '',
  praticienne_id: '',
  jour: '',
  heure_debut: '',
  variantes_choisies: [],
  option_ids: [],
  mode_paiement: 'orange_money',
  numero_paiement: '',
});

const soumettreReservationEnLigne = () => {
  bookingForm.prestation_id = quickPrestationId.value;
  bookingForm.praticienne_id = quickPraticienneId.value || null;
  bookingForm.jour = quickJour.value;
  bookingForm.heure_debut = quickHeure.value;
  bookingForm.variantes_choisies = Object.values(variantesChoisies.value);
  bookingForm.option_ids = optionIdsChoisies.value;
  bookingForm.numero_paiement = bookingForm.numero_paiement || bookingForm.telephone;

  bookingForm.post('/reservation-en-ligne', {
    preserveScroll: true,
    onSuccess: () => {
      showBookingModal.value = false;
      router.reload({ only: ['praticiennes', 'prestations'] });
    },
  });
};

// --- SUIVI & ANNULATION PAR LA CLIENTE ---
const showMesRdvModal = ref(false);
const telRecherche = ref('');
const mesCreneaux = computed(() => page.props.flash?.mes_creneaux || []);
const rechercheTelMsg = computed(() => page.props.flash?.recherche_tel_msg || null);

const rechercherMesRdv = () => {
  router.post(
    '/mes-reservations',
    { telephone: telRecherche.value },
    { preserveScroll: true }
  );
};

const annulerMonRdv = (creneauId, telephoneClient) => {
  if (!confirm('Confirmez-vous l’annulation de votre rendez-vous ?')) return;

  router.delete(`/reservation-en-ligne/${creneauId}/annuler`, {
    data: { telephone: telephoneClient },
    preserveScroll: true,
    onSuccess: () => {
      router.reload({ only: ['praticiennes', 'prestations'] });
      if (telRecherche.value) {
        rechercherMesRdv();
      }
    },
  });
};

const formatFcfa = (val) => `${Number(val || 0).toLocaleString('fr-FR')} FCFA`;
</script>

<template>
  <div class="min-h-screen bg-[#FFF9FB] text-gray-800 font-sans">
    <!-- NAVBAR -->
    <header class="sticky top-0 z-40 bg-white/90 backdrop-blur-md border-b border-pink-100">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
        <div class="flex items-center space-x-2.5">
          <div class="w-10 h-10 rounded-full bg-gradient-to-tr from-[#9D174D] to-[#EC4899] flex items-center justify-center text-white font-serif font-bold text-lg shadow-sm">
            IB
          </div>
          <div>
            <span class="font-serif text-xl font-bold tracking-tight text-[#831843]">Ifeyu Beauty</span>
            <span class="block text-[10px] uppercase tracking-[0.2em] text-pink-500">Institut & Soins</span>
          </div>
        </div>

        <nav class="hidden md:flex items-center space-x-8 text-sm font-medium text-gray-600">
          <a href="#accueil" class="text-[#9D174D] font-semibold">Accueil</a>
          <a href="#services" class="hover:text-[#9D174D] transition">Nos Soins</a>
          <a href="#categories" class="hover:text-[#9D174D] transition">Catégories</a>
          <a href="#engagements" class="hover:text-[#9D174D] transition">Nos Engagements</a>
        </nav>

        <div class="flex items-center gap-3">
          <button
            type="button"
            @click="showMesRdvModal = true"
            class="px-4 py-2 rounded-full border border-pink-200 text-[#9D174D] hover:bg-pink-50 text-xs font-semibold transition"
          >
            Mes rendez-vous
          </button>

          <button
            type="button"
            @click="ouvrirReservation()"
            class="px-5 py-2.5 rounded-full bg-[#9D174D] hover:bg-[#831843] text-white text-sm font-medium shadow-md shadow-pink-200 transition"
          >
            Prendre Rendez-vous
          </button>
        </div>
      </div>
    </header>

    <!-- HERO SECTION + BARRE DE RÉSERVATION RAPIDE -->
    <section id="accueil" class="relative bg-gradient-to-br from-[#FDF2F8] via-[#FCE7F3] to-[#FBCFE8]/50 pt-12 pb-24">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
          <div class="lg:col-span-6 space-y-6">
            <span class="inline-block px-3.5 py-1 rounded-full bg-white/80 text-[#9D174D] text-xs font-semibold tracking-wide border border-pink-200">
              Institut de Beauté & Bien-être • Douala
            </span>
            <h1 class="font-serif text-4xl sm:text-5xl lg:text-[54px] font-bold text-[#701A3C] leading-[1.12]">
              Révélez Votre <br />
              <span class="text-[#BE185D]">Beauté Naturelle</span>
            </h1>
            <p class="text-gray-600 text-base sm:text-lg max-w-lg leading-relaxed">
              Des soins capillaires, esthétiques et ongulaires sur-mesure prodigués par nos expertes certifiées. Réservez votre créneau en ligne en quelques clics.
            </p>
            <div class="flex flex-wrap items-center gap-4 pt-2">
              <button
                type="button"
                @click="ouvrirReservation()"
                class="px-7 py-3.5 rounded-full bg-[#9D174D] hover:bg-[#831843] text-white text-sm font-semibold shadow-lg shadow-pink-300/60 transition flex items-center gap-2"
              >
                <span>Explorer & Réserver</span>
                <span>&rarr;</span>
              </button>
              <a
                href="#services"
                class="px-6 py-3.5 rounded-full bg-white text-[#9D174D] border border-pink-200 hover:bg-pink-50 text-sm font-medium transition"
              >
                Voir la carte des soins
              </a>
            </div>
          </div>

          <div class="lg:col-span-6 flex justify-center">
            <div class="relative w-80 h-80 sm:w-96 sm:h-96 rounded-full bg-gradient-to-tr from-[#F472B6] to-[#FBCFE8] p-3 shadow-2xl">
              <div class="w-full h-full rounded-full bg-white overflow-hidden flex flex-col items-center justify-center text-center p-8 border-4 border-white">
                <div class="w-20 h-20 rounded-full bg-pink-50 flex items-center justify-center text-[#9D174D] font-serif text-3xl font-bold mb-4">
                  100%
                </div>
                <p class="font-serif text-xl font-bold text-[#701A3C]">Soin Personnalisé</p>
                <p class="text-xs text-gray-500 mt-2">
                  Choix de vos variantes, options et praticienne préférée avec confirmation instantanée.
                </p>
                <div class="mt-4 flex items-center gap-2 text-xs font-semibold text-[#9D174D] bg-pink-50 px-3 py-1.5 rounded-full">
                  <span>Orange Money • MTN MoMo • Espèces</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- 4 Piliers sous le Hero -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-12">
          <div class="bg-white/80 backdrop-blur p-4 rounded-2xl border border-pink-100 flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-pink-100 text-[#9D174D] flex items-center justify-center font-bold">✓</div>
            <div>
              <p class="text-xs font-bold text-gray-900">Expertes Certifiées</p>
              <p class="text-[11px] text-gray-500">Praticiennes qualifiées</p>
            </div>
          </div>
          <div class="bg-white/80 backdrop-blur p-4 rounded-2xl border border-pink-100 flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-pink-100 text-[#9D174D] flex items-center justify-center font-bold">✦</div>
            <div>
              <p class="text-xs font-bold text-gray-900">Produits Premium</p>
              <p class="text-[11px] text-gray-500">Soins testés & sûrs</p>
            </div>
          </div>
          <div class="bg-white/80 backdrop-blur p-4 rounded-2xl border border-pink-100 flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-pink-100 text-[#9D174D] flex items-center justify-center font-bold">♥</div>
            <div>
              <p class="text-xs font-bold text-gray-900">Soin Sur-Mesure</p>
              <p class="text-[11px] text-gray-500">Variantes & options</p>
            </div>
          </div>
          <div class="bg-white/80 backdrop-blur p-4 rounded-2xl border border-pink-100 flex items-center gap-3">
            <div class="w-10 h-10 rounded-full bg-pink-100 text-[#9D174D] flex items-center justify-center font-bold">⚡</div>
            <div>
              <p class="text-xs font-bold text-gray-900">Réservation Rapide</p>
              <p class="text-[11px] text-gray-500">Confirmation immédiate</p>
            </div>
          </div>
        </div>

        <!-- BARRE DE RÉSERVATION RAPIDE FLOTTANTE -->
        <div class="mt-8 bg-white rounded-2xl shadow-xl shadow-pink-200/50 border border-pink-100 p-4 sm:p-5">
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
            <div>
              <label class="block text-[11px] font-semibold uppercase tracking-wider text-pink-700 mb-1">Prestation</label>
              <select v-model="quickPrestationId" class="w-full rounded-xl border-pink-200 text-sm focus:border-[#9D174D] focus:ring-[#9D174D]">
                <option value="">Choisir un soin...</option>
                <option v-for="p in prestations" :key="p.id" :value="p.id">
                  {{ p.libelle }} ({{ formatFcfa(p.prix) }})
                </option>
              </select>
            </div>

            <div>
              <label class="block text-[11px] font-semibold uppercase tracking-wider text-pink-700 mb-1">Praticienne</label>
              <select v-model="quickPraticienneId" class="w-full rounded-xl border-pink-200 text-sm focus:border-[#9D174D] focus:ring-[#9D174D]">
                <option value="">1ère praticienne disponible</option>
                <option v-for="prat in praticiennesDisponibles" :key="prat.id" :value="prat.id">
                  {{ prat.prenom }} {{ prat.nom }}
                </option>
              </select>
            </div>

            <div>
              <label class="block text-[11px] font-semibold uppercase tracking-wider text-pink-700 mb-1">Date</label>
              <input v-model="quickJour" type="date" class="w-full rounded-xl border-pink-200 text-sm focus:border-[#9D174D] focus:ring-[#9D174D]" />
            </div>

            <div>
              <label class="block text-[11px] font-semibold uppercase tracking-wider text-pink-700 mb-1">Heure</label>
              <input v-model="quickHeure" type="time" class="w-full rounded-xl border-pink-200 text-sm focus:border-[#9D174D] focus:ring-[#9D174D]" />
            </div>

            <button
              type="button"
              @click="ouvrirReservation()"
              class="w-full py-2.5 px-5 rounded-xl bg-[#9D174D] hover:bg-[#831843] text-white text-sm font-semibold shadow-md transition"
            >
              Réserver maintenant
            </button>
          </div>
        </div>
      </div>
    </section>

    <!-- CONFIRMATION DE RÉSERVATION CLIENTE (SANS FACTURE OFFICIELLE) -->
    <section v-if="confirmationData" class="max-w-3xl mx-auto px-4 -mt-10 mb-12 relative z-20">
      <div class="bg-white rounded-3xl shadow-xl border-2 border-[#9D174D] p-6 sm:p-8 space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-pink-100 pb-4">
          <div>
            <span class="text-xs font-bold uppercase tracking-wider text-emerald-600">Rendez-vous Confirmé</span>
            <h2 class="font-serif text-2xl font-bold text-gray-900 mt-1">
              Merci {{ confirmationData.client.prenom }}, votre créneau est réservé !
            </h2>
          </div>
          <span class="px-3 py-1 rounded-full bg-pink-50 text-[#9D174D] border border-pink-200 text-xs font-bold">
            Estimation : {{ formatFcfa(confirmationData.prix_estime ?? confirmationData.facture?.reste_a_payer) }}
          </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm bg-[#FFF9FB] p-4 rounded-2xl border border-pink-100">
          <div>
            <p class="text-gray-500 text-xs">Prestation réservée</p>
            <p class="font-semibold text-gray-900">{{ confirmationData.prestation.libelle }}</p>
          </div>
          <div>
            <p class="text-gray-500 text-xs">Praticienne assignée</p>
            <p class="font-semibold text-gray-900">
              {{ confirmationData.praticienne.prenom }} {{ confirmationData.praticienne.nom }}
            </p>
          </div>
          <div>
            <p class="text-gray-500 text-xs">Date & Heure</p>
            <p class="font-semibold text-gray-900">
              Le {{ confirmationData.creneau.jour }} à {{ confirmationData.creneau.heure_debut }} ({{ confirmationData.creneau.duree }} min)
            </p>
          </div>
          <div>
            <p class="text-gray-500 text-xs">Règlement</p>
            <p class="font-semibold text-gray-900">À régler au salon (votre facture vous sera remise sur place)</p>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
          <p class="text-xs text-gray-500">
            Un imprévu ? Vous pouvez annuler ce rendez-vous tant qu'il n'a pas été encaissé.
          </p>
          <button
            type="button"
            @click="annulerMonRdv(confirmationData.creneau.id, confirmationData.client.telephone)"
            class="px-4 py-2 rounded-full border border-red-200 text-red-600 hover:bg-red-50 text-xs font-semibold transition"
          >
            Annuler ce rendez-vous
          </button>
        </div>
      </div>
    </section>

    <!-- CATÉGORIES & NOS SOINS PHARES -->
    <section id="services" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 space-y-8">
      <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 class="font-serif text-3xl font-bold text-[#701A3C]">Nos Soins Phares</h2>
          <p class="text-sm text-gray-500 mt-1">Sélectionnez un soin pour personnaliser vos options et bloquer votre créneau.</p>
        </div>

        <div id="categories" class="flex flex-wrap gap-2">
          <button
            type="button"
            @click="activeCategorieId = ''"
            :class="activeCategorieId === '' ? 'bg-[#9D174D] text-white' : 'bg-white text-gray-700 border border-pink-200 hover:bg-pink-50'"
            class="px-4 py-1.5 rounded-full text-xs font-medium transition"
          >
            Tous les soins
          </button>
          <button
            v-for="cat in categories"
            :key="cat.id"
            type="button"
            @click="activeCategorieId = cat.id"
            :class="activeCategorieId === cat.id ? 'bg-[#9D174D] text-white' : 'bg-white text-gray-700 border border-pink-200 hover:bg-pink-50'"
            class="px-4 py-1.5 rounded-full text-xs font-medium transition"
          >
            {{ cat.libelle }}
          </button>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        <div
          v-for="(prest, index) in prestationsVitrine"
          :key="prest.id"
          class="group bg-white rounded-3xl border border-pink-100 shadow-sm hover:shadow-xl hover:shadow-pink-100/60 overflow-hidden flex flex-col justify-between transition"
        >
          <div>
            <div class="relative h-44 bg-gradient-to-br from-[#FCE7F3] to-[#FBCFE8] flex items-center justify-center p-6">
              <span
                class="absolute top-3 left-3 px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider text-white"
                :class="index % 2 === 0 ? 'bg-[#9D174D]' : 'bg-amber-500'"
              >
                {{ index % 2 === 0 ? 'Populaire' : 'Tendance' }}
              </span>
              <span class="font-serif text-4xl font-bold text-[#9D174D]/30 select-none text-center">
                {{ prest.categorie?.libelle || 'Soin' }}
              </span>
            </div>

            <div class="p-5 space-y-2">
              <span class="text-[11px] font-semibold text-pink-600 uppercase tracking-wide">
                {{ prest.categorie?.libelle }}
              </span>
              <h3 class="font-serif text-lg font-bold text-gray-900 group-hover:text-[#9D174D] transition">
                {{ prest.libelle }}
              </h3>
              <p class="text-xs text-gray-500">
                Durée estimée : {{ prest.duree }} min • Personnalisable
              </p>
            </div>
          </div>

          <div class="px-5 pb-5 pt-2 flex items-center justify-between border-t border-pink-50">
            <div>
              <span class="text-[11px] text-gray-400 block">À partir de</span>
              <span class="text-base font-bold text-[#9D174D]">{{ formatFcfa(prest.prix) }}</span>
            </div>
            <button
              type="button"
              @click="ouvrirReservation(prest.id)"
              class="px-4 py-2 rounded-full bg-pink-50 hover:bg-[#9D174D] text-[#9D174D] hover:text-white text-xs font-semibold transition"
            >
              Réserver
            </button>
          </div>
        </div>
      </div>
    </section>

    <!-- BANNIÈRE OFFRE SPÉCIALE -->
    <section id="engagements" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">
      <div class="rounded-3xl bg-gradient-to-r from-[#500724] via-[#831843] to-[#9D174D] text-white p-8 sm:p-12 flex flex-col md:flex-row items-center justify-between gap-6 shadow-xl">
        <div class="space-y-2 text-center md:text-left">
          <span class="text-xs uppercase tracking-widest text-pink-200 font-semibold">Réservation en ligne 24h/24</span>
          <h2 class="font-serif text-3xl font-bold">Bloquez votre créneau en quelques clics</h2>
          <p class="text-sm text-pink-100 max-w-xl">
            Choisissez votre soin, votre praticienne et votre créneau. Le règlement s'effectue directement au salon (Espèces, Orange Money ou MTN MoMo). Contact : 699 81 49 92.
          </p>
        </div>
        <button
          type="button"
          @click="ouvrirReservation()"
          class="px-7 py-3.5 rounded-full bg-white text-[#9D174D] hover:bg-pink-50 text-sm font-bold shadow-lg whitespace-nowrap transition"
        >
          Réserver mon soin
        </button>
      </div>
    </section>

    <!-- MODALE DE RÉSERVATION CLIENTE -->
    <div v-if="showBookingModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4 overflow-y-auto">
      <div class="bg-white rounded-3xl shadow-2xl max-w-2xl w-full overflow-hidden my-8">
        <div class="px-6 py-5 bg-gradient-to-r from-[#FDF2F8] to-[#FCE7F3] border-b border-pink-100 flex items-center justify-between">
          <div>
            <h3 class="font-serif text-xl font-bold text-[#701A3C]">Réservation de votre soin</h3>
            <p class="text-xs text-gray-600">Personnalisez votre prestation et bloquez votre créneau</p>
          </div>
          <button @click="showBookingModal = false" class="text-gray-500 hover:text-gray-800 text-2xl leading-none">&times;</button>
        </div>

        <form @submit.prevent="soumettreReservationEnLigne" class="p-6 space-y-5 max-h-[80vh] overflow-y-auto">
          <!-- 1. Choix Prestation, Date, Heure & Praticienne -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
              <label class="block text-xs font-semibold text-gray-700 mb-1">Prestation souhaitée *</label>
              <select v-model="quickPrestationId" class="w-full rounded-xl border-gray-300 text-sm" required>
                <option v-for="p in prestations" :key="p.id" :value="p.id">
                  {{ p.libelle }} ({{ formatFcfa(p.prix) }} • {{ p.duree }} min)
                </option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Date *</label>
              <input v-model="quickJour" type="date" class="w-full rounded-xl border-gray-300 text-sm" required />
            </div>

            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Heure souhaitée *</label>
              <input v-model="quickHeure" type="time" class="w-full rounded-xl border-gray-300 text-sm" required />
            </div>

            <div class="sm:col-span-2">
              <label class="block text-xs font-semibold text-gray-700 mb-1">Praticienne</label>
              <select v-model="quickPraticienneId" class="w-full rounded-xl border-gray-300 text-sm">
                <option value="">Peu importe (1ère praticienne disponible)</option>
                <option v-for="prat in praticiennesDisponibles" :key="prat.id" :value="prat.id">
                  {{ prat.prenom }} {{ prat.nom }} — {{ prat.role }}
                </option>
              </select>
              <p v-if="bookingForm.errors.heure_debut" class="text-xs text-red-600 mt-1">
                {{ bookingForm.errors.heure_debut }}
              </p>
            </div>
          </div>

          <!-- 2. Variantes & Options du soin -->
          <div v-if="selectedPrestation?.variantes?.length || selectedPrestation?.options?.length" class="p-4 rounded-2xl bg-[#FFF9FB] border border-pink-100 space-y-3">
            <p class="text-xs font-bold uppercase tracking-wider text-[#9D174D]">Personnalisation du soin</p>

            <div v-for="grp in selectedPrestation.variantes" :key="grp.id">
              <label class="block text-xs font-medium text-gray-700 mb-1">{{ grp.nom }}</label>
              <select v-model="variantesChoisies[grp.id]" class="w-full rounded-xl border-pink-200 text-sm">
                <option v-for="(val, idx) in grp.valeurs" :key="idx" :value="{ nom: grp.nom, ...val }">
                  {{ val.libelle }} (+{{ formatFcfa(val.supp_prix) }} / +{{ val.supp_duree }} min)
                </option>
              </select>
            </div>

            <div v-if="selectedPrestation.options?.length" class="space-y-1.5 pt-1">
              <label class="block text-xs font-medium text-gray-700">Options supplémentaires</label>

              <label
                v-for="opt in selectedPrestation.options"
                :key="opt.id"
                :class="
                  estOptionDisponible(opt)
                    ? 'bg-white border-pink-100 hover:border-[#9D174D]/40 cursor-pointer'
                    : 'bg-gray-50 border-gray-200 opacity-60 cursor-not-allowed'
                "
                class="flex items-center justify-between p-2.5 rounded-xl border text-xs transition"
              >
                <span class="flex items-center gap-2">
                  <input
                    type="checkbox"
                    :value="opt.id"
                    v-model="optionIdsChoisies"
                    :disabled="!estOptionDisponible(opt)"
                    class="rounded text-[#9D174D] focus:ring-[#9D174D] disabled:opacity-40"
                  />
                  <span :class="!estOptionDisponible(opt) ? 'line-through text-gray-400' : 'text-gray-800 font-medium'">
                    {{ opt.nom }}
                  </span>
                  <span
                    v-if="!estOptionDisponible(opt)"
                    class="px-2 py-0.5 rounded-full bg-red-100 text-red-700 text-[10px] font-semibold"
                  >
                    Rupture de stock
                  </span>
                </span>

                <span class="font-semibold text-[#9D174D]">
                  <template v-if="prixOption(opt) > 0">
                    +{{ formatFcfa(prixOption(opt)) }}
                  </template>
                  <template v-else>
                    Inclus
                  </template>
                  <span v-if="opt.supp_duree > 0" class="text-gray-400 font-normal"> • +{{ opt.supp_duree }}m</span>
                </span>
              </label>

              <p v-if="bookingForm.errors.option_ids" class="text-xs text-red-600 mt-1">
                {{ bookingForm.errors.option_ids }}
              </p>
            </div>
          </div>

          <!-- 3. Vos coordonnées -->
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Prénom *</label>
              <input v-model="bookingForm.prenom" type="text" class="w-full rounded-xl border-gray-300 text-sm" required />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Nom *</label>
              <input v-model="bookingForm.nom" type="text" class="w-full rounded-xl border-gray-300 text-sm" required />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Téléphone / WhatsApp *</label>
              <input v-model="bookingForm.telephone" type="text" placeholder="Ex: 699814992" class="w-full rounded-xl border-gray-300 text-sm" required />
            </div>
          </div>

          <!-- 4. Récapitulatif tarifaire & Mode de règlement prévu au salon -->
          <div class="p-4 rounded-2xl bg-pink-50/70 border border-pink-200 space-y-3">
            <div class="flex justify-between text-sm">
              <span class="text-gray-600">Total estimé du soin ({{ dureeTotale }} min) :</span>
              <strong class="text-base text-[#9D174D]">{{ formatFcfa(prixTotal) }}</strong>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
              <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Mode de règlement prévu au salon</label>
                <select v-model="bookingForm.mode_paiement" class="w-full rounded-xl border-gray-300 text-sm">
                  <option value="especes">Espèces</option>
                  <option value="orange_money">Orange Money</option>
                  <option value="mtn_momo">MTN Mobile Money</option>
                  <option value="carte">Carte Bancaire</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Numéro de contact *</label>
                <input
                  v-model="bookingForm.numero_paiement"
                  type="text"
                  placeholder="Ex: 699814992"
                  class="w-full rounded-xl border-gray-300 text-sm"
                  required
                />
              </div>
            </div>

            <p class="text-[11px] text-gray-600">
              Votre créneau sera réservé immédiatement. Le règlement et la remise de votre facture officielle s'effectueront directement au salon.
            </p>
          </div>

          <div class="flex justify-end gap-3 pt-2">
            <button
              type="button"
              @click="showBookingModal = false"
              class="px-5 py-2.5 rounded-full border border-gray-300 text-sm text-gray-700"
            >
              Annuler
            </button>
            <button
              type="submit"
              :disabled="bookingForm.processing"
              class="px-7 py-2.5 rounded-full bg-[#9D174D] hover:bg-[#831843] text-white text-sm font-semibold shadow-md disabled:opacity-50"
            >
              Confirmer la réservation ({{ formatFcfa(prixTotal) }})
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODALE SUIVI & ANNULATION CLIENTE -->
    <div v-if="showMesRdvModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
      <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden">
        <div class="px-6 py-4 bg-[#FDF2F8] border-b border-pink-100 flex items-center justify-between">
          <h3 class="font-serif text-lg font-bold text-[#701A3C]">Mes rendez-vous à venir</h3>
          <button @click="showMesRdvModal = false" class="text-gray-500 hover:text-gray-800 text-2xl leading-none">&times;</button>
        </div>

        <div class="p-6 space-y-4">
          <form @submit.prevent="rechercherMesRdv" class="flex gap-2">
            <input
              v-model="telRecherche"
              type="text"
              placeholder="Votre numéro de téléphone (ex: 699814992)"
              class="flex-1 rounded-xl border-gray-300 text-sm"
              required
            />
            <button
              type="submit"
              class="px-4 py-2 rounded-xl bg-[#9D174D] text-white text-xs font-semibold hover:bg-[#831843]"
            >
              Rechercher
            </button>
          </form>

          <div v-if="$page.props.flash?.success_annulation_client" class="p-3 rounded-xl bg-emerald-50 text-emerald-700 text-xs">
            {{ $page.props.flash.success_annulation_client }}
          </div>

          <div v-if="$page.props.errors?.annulation_client" class="p-3 rounded-xl bg-red-50 text-red-700 text-xs">
            {{ $page.props.errors.annulation_client }}
          </div>

          <p v-if="rechercheTelMsg" class="text-xs text-gray-500 text-center py-4">
            {{ rechercheTelMsg }}
          </p>

          <div v-if="mesCreneaux.length > 0" class="space-y-3 max-h-72 overflow-y-auto">
            <div
              v-for="cr in mesCreneaux"
              :key="cr.id"
              class="p-4 rounded-2xl border border-pink-100 bg-[#FFF9FB] flex items-center justify-between gap-3"
            >
              <div class="text-xs space-y-1">
                <p class="font-bold text-gray-900 text-sm">{{ cr.prestation?.libelle }}</p>
                <p class="text-[#9D174D] font-medium">
                  Le {{ cr.jour }} à {{ cr.heure_debut?.slice(0, 5) }} ({{ cr.duree }} min)
                </p>
                <p class="text-gray-500">
                  Praticienne : {{ cr.praticienne?.prenom }} {{ cr.praticienne?.nom }}
                </p>
              </div>

              <button
                v-if="cr.peut_annuler"
                type="button"
                @click="annulerMonRdv(cr.id, telRecherche)"
                class="px-3.5 py-2 rounded-xl border border-red-200 text-red-600 hover:bg-red-600 hover:text-white text-xs font-semibold transition shrink-0"
              >
                Annuler
              </button>
              <span v-else class="text-[11px] text-gray-400">Contacter le salon</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>