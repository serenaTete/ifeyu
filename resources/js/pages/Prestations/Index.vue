<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const props = defineProps({
  categories: { type: Array, default: () => [] },
  prestations: { type: Array, default: () => [] },
  produits: { type: Array, default: () => [] },
  categorieProduits: { type: Array, default: () => [] },
  produitVariantes: { type: Array, default: () => [] },
});

const search = ref('');
const mainSection = ref('prestations'); // 'prestations' | 'produits' | 'referentiels_produits'

// =========================================================================
// 1. FILTRAGE DYNAMIQUE & HELPERS DE CALCUL (PRIX & DURÉE)
// =========================================================================
const filteredCategories = computed(() => {
  if (!search.value) return props.categories;
  return props.categories.filter(c =>
    c.libelle.toLowerCase().includes(search.value.toLowerCase())
  );
});

const filteredPrestations = computed(() => {
  if (!search.value) return props.prestations;
  const q = search.value.toLowerCase();
  return props.prestations.filter(p =>
    p.libelle.toLowerCase().includes(q) ||
    p.categorie?.libelle.toLowerCase().includes(q)
  );
});

const filteredProduits = computed(() => {
  if (!search.value) return props.produits;
  const q = search.value.toLowerCase();
  return props.produits.filter(p =>
    p.nom.toLowerCase().includes(q) ||
    p.categorie?.nom.toLowerCase().includes(q) ||
    p.variant_valeur?.toLowerCase().includes(q)
  );
});

// Calcule le coût effectif d'une option (produit * quantité si lié au stock, sinon supp_prix)
const getOptionPrix = (opt) => {
  if (opt.lier_stock && opt.produit) {
    const coutProduit = Number(opt.produit.prix_vente || 0) * Number(opt.quantite_stock || 1);
    return Number(opt.supp_prix || 0) > 0 ? Number(opt.supp_prix) : coutProduit;
  }
  return Number(opt.supp_prix || 0);
};

// Fourchette de prix dynamique (Base -> Base + Suppléments variantes & options)
const getPrixRange = (prest) => {
  let minSupp = 0;
  let maxSupp = 0;

  (prest.variantes || []).filter(v => v.est_actif).forEach(v => {
    const prixVals = (v.valeurs || []).map(val => Number(val.supp_prix || 0));
    if (prixVals.length) {
      minSupp += Math.min(...prixVals);
      maxSupp += Math.max(...prixVals);
    }
  });

  (prest.options || []).forEach(opt => {
    maxSupp += getOptionPrix(opt);
  });

  const base = Number(prest.prix || 0);
  if (maxSupp === 0) return `${base.toLocaleString()} FCFA`;
  return `${(base + minSupp).toLocaleString()} - ${(base + maxSupp).toLocaleString()} FCFA`;
};

// Fourchette de durée dynamique (Base -> Base + Suppléments variantes & options)
const getDureeRange = (prest) => {
  let minSupp = 0;
  let maxSupp = 0;

  (prest.variantes || []).filter(v => v.est_actif).forEach(v => {
    const dureeVals = (v.valeurs || []).map(val => Number(val.supp_duree || 0));
    if (dureeVals.length) {
      minSupp += Math.min(...dureeVals);
      maxSupp += Math.max(...dureeVals);
    }
  });

  (prest.options || []).forEach(opt => {
    maxSupp += Number(opt.supp_duree || 0);
  });

  const base = Number(prest.duree || 0);
  if (maxSupp === 0) return `${base} min`;
  return `${base + minSupp} - ${base + maxSupp} min`;
};

// Recalcule automatiquement le prix d'une option lorsqu'on change le produit ou la quantité
const recalculerPrixOption = (optObj) => {
  if (!optObj.lier_stock || !optObj.produit_id) return;
  const prod = props.produits.find(p => p.id === optObj.produit_id);
  if (prod) {
    const qte = Math.max(1, Number(optObj.quantite_stock || 1));
    optObj.supp_prix = Number(prod.prix_vente || 0) * qte;
  }
};

// =========================================================================
// 2. GESTION CATÉGORIES DE PRESTATIONS & PRESTATIONS
// =========================================================================
const showCategorieModal = ref(false);
const editingCategorie = ref(null);
const categorieForm = useForm({ libelle: '' });

const openCreateCategorie = () => {
  editingCategorie.value = null;
  categorieForm.reset();
  categorieForm.clearErrors();
  showCategorieModal.value = true;
};

const openEditCategorie = (categorie) => {
  editingCategorie.value = categorie;
  categorieForm.libelle = categorie.libelle;
  categorieForm.clearErrors();
  showCategorieModal.value = true;
};

const submitCategorie = () => {
  if (editingCategorie.value) {
    categorieForm.put(`/categories/${editingCategorie.value.id}`, {
      onSuccess: () => (showCategorieModal.value = false),
    });
  } else {
    categorieForm.post('/categories', {
      onSuccess: () => (showCategorieModal.value = false),
    });
  }
};

const deleteCategorie = (categorie) => {
  if (confirm(`Supprimer la catégorie "${categorie.libelle}" ?`)) {
    router.delete(`/categories/${categorie.id}`);
  }
};

const showPrestationModal = ref(false);
const editingPrestation = ref(null);
const createModalTab = ref('infos');

const prestationForm = useForm({
  categorie_id: '',
  libelle: '',
  prix: '',
  duree: '',
  variantes: [],
  options: [],
});

const openCreatePrestation = () => {
  editingPrestation.value = null;
  createModalTab.value = 'infos';
  prestationForm.reset();
  prestationForm.variantes = [];
  prestationForm.options = [];
  prestationForm.clearErrors();
  showPrestationModal.value = true;
};

const openEditPrestation = (prestation) => {
  editingPrestation.value = prestation;
  createModalTab.value = 'infos';
  prestationForm.categorie_id = prestation.categorie_id;
  prestationForm.libelle = prestation.libelle;
  prestationForm.prix = prestation.prix;
  prestationForm.duree = prestation.duree;
  prestationForm.clearErrors();
  showPrestationModal.value = true;
};

const addCreateVariante = () => {
  prestationForm.variantes.push({
    nom: '',
    est_actif: true,
    valeurs: [{ libelle: '', supp_prix: 0, supp_duree: 0 }],
  });
};

const addCreateVarianteValeur = (vIdx) => {
  prestationForm.variantes[vIdx].valeurs.push({ libelle: '', supp_prix: 0, supp_duree: 0 });
};

const removeCreateVarianteValeur = (vIdx, valIdx) => {
  if (prestationForm.variantes[vIdx].valeurs.length > 1) {
    prestationForm.variantes[vIdx].valeurs.splice(valIdx, 1);
  }
};

const removeCreateVariante = (vIdx) => {
  prestationForm.variantes.splice(vIdx, 1);
};

const addCreateOption = () => {
  prestationForm.options.push({
    nom: '',
    supp_prix: 0,
    supp_duree: 0,
    lier_stock: false,
    produit_id: '',
    quantite_stock: 1,
  });
};

const removeCreateOption = (oIdx) => {
  prestationForm.options.splice(oIdx, 1);
};

const submitPrestation = () => {
  if (editingPrestation.value) {
    prestationForm.put(`/prestations/${editingPrestation.value.id}`, {
      onSuccess: () => (showPrestationModal.value = false),
    });
  } else {
    prestationForm.post('/prestations', {
      onSuccess: () => (showPrestationModal.value = false),
    });
  }
};

const deletePrestation = (prestation) => {
  if (confirm(`Supprimer la prestation "${prestation.libelle}" ?`)) {
    router.delete(`/prestations/${prestation.id}`);
  }
};

// =========================================================================
// 3. PARAMÉTRAGE AVANCÉ D'UNE PRESTATION EXISTANTE (Modale dédiée)
// =========================================================================
const paramPrestationId = ref(null);
const activeTab = ref('variantes');
const simVariantesSelection = ref({});
const simOptionIds = ref([]);

const paramPrestation = computed(() =>
  props.prestations.find(p => p.id === paramPrestationId.value) || null
);

const prixSimule = computed(() => {
  if (!paramPrestation.value) return 0;
  let total = Number(paramPrestation.value.prix || 0);
  Object.values(simVariantesSelection.value).forEach(val => {
    if (val) total += Number(val.supp_prix || 0);
  });
  (paramPrestation.value.options || []).forEach(opt => {
    if (simOptionIds.value.includes(opt.id)) {
      total += getOptionPrix(opt);
    }
  });
  return total;
});

const dureeSimulee = computed(() => {
  if (!paramPrestation.value) return 0;
  let total = Number(paramPrestation.value.duree || 0);
  Object.values(simVariantesSelection.value).forEach(val => {
    if (val) total += Number(val.supp_duree || 0);
  });
  (paramPrestation.value.options || []).forEach(opt => {
    if (simOptionIds.value.includes(opt.id)) total += Number(opt.supp_duree || 0);
  });
  return total;
});

const openParametrage = (prestation) => {
  paramPrestationId.value = prestation.id;
  activeTab.value = 'variantes';
  simVariantesSelection.value = {};
  simOptionIds.value = [];
  varianteForm.reset();
  varianteForm.valeurs = [{ libelle: '', supp_prix: 0, supp_duree: 0 }];
  optionForm.reset();
};

const varianteForm = useForm({
  nom: '',
  est_actif: true,
  valeurs: [{ libelle: '', supp_prix: 0, supp_duree: 0 }],
});

const addValeurVariante = () => {
  varianteForm.valeurs.push({ libelle: '', supp_prix: 0, supp_duree: 0 });
};

const removeValeurVariante = (index) => {
  if (varianteForm.valeurs.length > 1) varianteForm.valeurs.splice(index, 1);
};

const submitVariante = () => {
  if (!paramPrestation.value) return;
  varianteForm.post(`/prestations/${paramPrestation.value.id}/variantes`, {
    preserveScroll: true,
    onSuccess: () => {
      varianteForm.reset();
      varianteForm.valeurs = [{ libelle: '', supp_prix: 0, supp_duree: 0 }];
    },
  });
};

const toggleVariante = (variante) => {
  router.patch(`/prestation-variantes/${variante.id}/activer`, {}, { preserveScroll: true });
};

const deleteVariante = (variante) => {
  if (confirm(`Supprimer la variante "${variante.nom}" ?`)) {
    router.delete(`/prestation-variantes/${variante.id}`, { preserveScroll: true });
  }
};

const optionForm = useForm({
  nom: '',
  supp_prix: 0,
  supp_duree: 0,
  lier_stock: false,
  produit_id: '',
  quantite_stock: 1,
});

const submitOption = () => {
  if (!paramPrestation.value) return;
  optionForm.post(`/prestations/${paramPrestation.value.id}/options`, {
    preserveScroll: true,
    onSuccess: () => optionForm.reset(),
  });
};

const deleteOption = (option) => {
  if (confirm(`Supprimer l'option "${option.nom}" ?`)) {
    router.delete(`/prestation-options/${option.id}`, { preserveScroll: true });
  }
};

// =========================================================================
// 4. GESTION INDÉPENDANTE DES PRODUITS, CATÉGORIES & VARIANTES PRODUITS
// =========================================================================
const catProduitForm = useForm({
  nom: '',
  parent_id: '',
});

const submitCatProduit = () => {
  catProduitForm.post('/categorie-produits', {
    preserveScroll: true,
    onSuccess: () => catProduitForm.reset(),
  });
};

const deleteCatProduit = (id) => {
  if (confirm('Supprimer cette catégorie de produit ?')) {
    router.delete(`/categorie-produits/${id}`, { preserveScroll: true });
  }
};

const varProduitForm = useForm({
  nom: '',
  est_actif: true,
  valeurs: [{ libelle: '', prix_vente: 0 }],
});

const addValeurVarProduit = () => {
  varProduitForm.valeurs.push({ libelle: '', prix_vente: 0 });
};

const removeValeurVarProduit = (index) => {
  if (varProduitForm.valeurs.length > 1) {
    varProduitForm.valeurs.splice(index, 1);
  }
};

const submitVarProduit = () => {
  varProduitForm.post('/produit-variantes', {
    preserveScroll: true,
    onSuccess: () => {
      varProduitForm.reset();
      varProduitForm.valeurs = [{ libelle: '', prix_vente: 0 }];
    },
  });
};

const deleteVarProduit = (id) => {
  if (confirm('Supprimer cette variante produit ?')) {
    router.delete(`/produit-variantes/${id}`, { preserveScroll: true });
  }
};

const showProduitModal = ref(false);
const produitForm = useForm({
  categorie_produit_id: '',
  variant_id: '',
  variant_valeur: '',
  nom: '',
  prix_achat: 0,
  prix_vente: 0,
  type_usage: 'mixte',
  stock: 0,
  seuil_alerte: 3,
});

const selectedProduitVariante = computed(() => {
  if (!produitForm.variant_id) return null;
  return props.produitVariantes.find(v => v.id === produitForm.variant_id) || null;
});

const onSelectVariantValeur = () => {
  if (!selectedProduitVariante.value || !produitForm.variant_valeur) return;
  const valObj = selectedProduitVariante.value.valeurs?.find(
    v => v.libelle === produitForm.variant_valeur
  );
  if (valObj && valObj.prix_vente !== undefined) {
    produitForm.prix_vente = Number(valObj.prix_vente);
  }
};

const openCreateProduit = () => {
  produitForm.reset();
  produitForm.clearErrors();
  showProduitModal.value = true;
};

const submitProduit = () => {
  produitForm.post('/produits', {
    preserveScroll: true,
    onSuccess: () => {
      produitForm.reset();
      showProduitModal.value = false;
    },
  });
};

const deleteProduit = (id) => {
  if (confirm('Supprimer ce produit ?')) {
    router.delete(`/produits/${id}`, { preserveScroll: true });
  }
};
</script>

<template>
  <AdminLayout @search="(q) => (search = q)">
    <!-- En-tête & Navigation par Onglets -->
    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
      <div>
        <h1 class="text-2xl font-bold text-gray-800">Catalogue & Paramétrage</h1>
        <p class="text-xs text-gray-500 mt-0.5">Gérez vos prestations, variantes, options et produits en stock</p>
      </div>

      <div class="flex bg-[#FBECEF] p-1 rounded-xl">
        <button
          @click="mainSection = 'prestations'"
          :class="mainSection === 'prestations' ? 'bg-[#7A182D] text-white shadow-xs' : 'text-[#7A182D] hover:bg-white/50'"
          class="px-4 py-2 rounded-lg text-xs font-semibold transition"
        >
          Prestations & Catégories
        </button>
        <button
          @click="mainSection = 'produits'"
          :class="mainSection === 'produits' ? 'bg-[#7A182D] text-white shadow-xs' : 'text-[#7A182D] hover:bg-white/50'"
          class="px-4 py-2 rounded-lg text-xs font-semibold transition"
        >
          Produits ({{ produits.length }})
        </button>
        <button
          @click="mainSection = 'referentiels_produits'"
          :class="mainSection === 'referentiels_produits' ? 'bg-[#7A182D] text-white shadow-xs' : 'text-[#7A182D] hover:bg-white/50'"
          class="px-4 py-2 rounded-lg text-xs font-semibold transition"
        >
          Catégories & Variantes Produits
        </button>
      </div>
    </div>

    <!-- =================================================================== -->
    <!-- SECTION 1 : PRESTATIONS & CATÉGORIES DE PRESTATIONS                 -->
    <!-- =================================================================== -->
    <div v-if="mainSection === 'prestations'">
      <div class="flex justify-end gap-3 mb-6">
        <button
          @click="openCreateCategorie"
          class="px-4 py-2.5 rounded-xl bg-[#FBECEF] text-[#7A182D] font-semibold text-sm hover:bg-[#f5d5dc] transition"
        >
          + Nouvelle Catégorie
        </button>
        <button
          @click="openCreatePrestation"
          class="px-5 py-2.5 rounded-xl bg-[#7A182D] text-white font-semibold text-sm hover:bg-[#5E1122] transition shadow-sm"
        >
          + Créer Prestation
        </button>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
        <div class="bg-[#FBECEF] rounded-2xl p-6 flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-gray-600 mb-2">Total Catégories</p>
            <div class="w-10 h-10 rounded-xl bg-[#7A182D]/10 text-[#7A182D] flex items-center justify-center font-bold">#</div>
          </div>
          <span class="text-4xl font-bold text-gray-800">{{ categories.length }}</span>
        </div>

        <div class="bg-[#FBECEF] rounded-2xl p-6 flex items-center justify-between">
          <div>
            <p class="text-sm font-medium text-gray-600 mb-2">Total Prestations</p>
            <div class="w-10 h-10 rounded-xl bg-[#7A182D]/10 text-[#7A182D] flex items-center justify-center font-bold">★</div>
          </div>
          <span class="text-4xl font-bold text-gray-800">{{ prestations.length }}</span>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Catégories -->
        <div class="lg:col-span-4 bg-white border border-gray-100 rounded-2xl shadow-sm overflow-hidden">
          <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-bold text-gray-800">Catégories de Prestations</h2>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
              <thead class="bg-[#FBECEF] text-[#7A182D] font-semibold">
                <tr>
                  <th class="py-3 px-4">Libellé</th>
                  <th class="py-3 px-4 text-right">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="cat in filteredCategories" :key="cat.id" class="hover:bg-gray-50">
                  <td class="py-3 px-4 font-medium text-gray-800">{{ cat.libelle }}</td>
                  <td class="py-3 px-4 text-right space-x-1.5">
                    <button @click="openEditCategorie(cat)" class="px-2.5 py-1 rounded-full border border-[#7A182D]/30 text-[#7A182D] text-xs hover:bg-[#FBECEF]">Modifier</button>
                    <button @click="deleteCategorie(cat)" class="px-2.5 py-1 rounded-full border border-red-200 text-red-600 text-xs hover:bg-red-50">Supprimer</button>
                  </td>
                </tr>
                <tr v-if="filteredCategories.length === 0">
                  <td colspan="2" class="py-6 text-center text-gray-400 text-xs">Aucune catégorie trouvée.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Prestations -->
        <div class="lg:col-span-8 bg-white border border-gray-100 rounded-2xl shadow-sm overflow-hidden">
          <div class="px-5 py-4 border-b border-gray-100">
            <h2 class="font-bold text-gray-800">Prestations</h2>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
              <thead class="bg-[#FBECEF] text-[#7A182D] font-semibold">
                <tr>
                  <th class="py-3 px-4">Prestation</th>
                  <th class="py-3 px-4">Catégorie</th>
                  <th class="py-3 px-4">Tarif (Base / Avec suppl.)</th>
                  <th class="py-3 px-4">Durée (Base / Avec suppl.)</th>
                  <th class="py-3 px-4 text-right">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="prest in filteredPrestations" :key="prest.id" class="hover:bg-gray-50">
                  <td class="py-3 px-4">
                    <div class="font-semibold text-gray-800">{{ prest.libelle }}</div>
                    <div class="flex gap-1.5 mt-1">
                      <span class="text-[11px] px-2 py-0.5 rounded-full bg-amber-50 text-amber-800">
                        {{ prest.variantes?.length || 0 }} var.
                      </span>
                      <span class="text-[11px] px-2 py-0.5 rounded-full bg-sky-50 text-sky-800">
                        {{ prest.options?.length || 0 }} opt.
                      </span>
                    </div>
                  </td>
                  <td class="py-3 px-4 text-gray-600">
                    <span class="px-2.5 py-0.5 rounded-full bg-gray-100 text-xs font-medium">{{ prest.categorie?.libelle || '—' }}</span>
                  </td>
                  <td class="py-3 px-4">
                    <div class="font-semibold text-[#7A182D]">{{ getPrixRange(prest) }}</div>
                    <div v-if="(prest.variantes?.length || 0) > 0 || (prest.options?.length || 0) > 0" class="text-[11px] text-gray-400">
                      Base : {{ prest.prix.toLocaleString() }} FCFA
                    </div>
                  </td>
                  <td class="py-3 px-4 text-gray-600">
                    <div class="font-medium text-gray-800">{{ getDureeRange(prest) }}</div>
                    <div v-if="(prest.variantes?.length || 0) > 0 || (prest.options?.length || 0) > 0" class="text-[11px] text-gray-400">
                      Base : {{ prest.duree }} min
                    </div>
                  </td>
                  <td class="py-3 px-4 text-right space-x-1 whitespace-nowrap">
                    <button @click="openParametrage(prest)" class="px-2.5 py-1 rounded-full bg-[#7A182D] text-white text-xs font-medium hover:bg-[#5E1122]">Paramétrer</button>
                    <button @click="openEditPrestation(prest)" class="px-2.5 py-1 rounded-full border border-[#7A182D]/30 text-[#7A182D] text-xs hover:bg-[#FBECEF]">Modifier</button>
                    <button @click="deletePrestation(prest)" class="px-2.5 py-1 rounded-full border border-red-200 text-red-600 text-xs hover:bg-red-50">Supprimer</button>
                  </td>
                </tr>
                <tr v-if="filteredPrestations.length === 0">
                  <td colspan="5" class="py-6 text-center text-gray-400 text-xs">Aucune prestation enregistrée.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- =================================================================== -->
    <!-- SECTION 2 : GESTION INDÉPENDANTE DES PRODUITS                       -->
    <!-- =================================================================== -->
    <div v-if="mainSection === 'produits'" class="space-y-6">
      <div class="flex justify-end">
        <button @click="openCreateProduit" class="px-5 py-2.5 rounded-xl bg-[#7A182D] text-white font-semibold text-sm hover:bg-[#5E1122]">
          + Ajouter un Produit
        </button>
      </div>

      <div class="bg-white border border-gray-100 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100">
          <h2 class="font-bold text-gray-800">Catalogue Produits (Vente & Cabine)</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="bg-[#FBECEF] text-[#7A182D] font-semibold">
              <tr>
                <th class="py-3 px-4">Produit</th>
                <th class="py-3 px-4">Catégorie</th>
                <th class="py-3 px-4">Variante / Valeur choisie</th>
                <th class="py-3 px-4">Prix Vente</th>
                <th class="py-3 px-4">Stock</th>
                <th class="py-3 px-4 text-right">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="prod in filteredProduits" :key="prod.id" class="hover:bg-gray-50">
                <td class="py-3 px-4 font-semibold text-gray-800">{{ prod.nom }}</td>
                <td class="py-3 px-4 text-gray-600">{{ prod.categorie?.nom || '—' }}</td>
                <td class="py-3 px-4 text-xs">
                  <span v-if="prod.variante" class="px-2.5 py-1 rounded-full bg-[#FBECEF] text-[#7A182D] font-semibold">
                    {{ prod.variante.nom }} : {{ prod.variant_valeur || '—' }}
                  </span>
                  <span v-else class="text-gray-400">Standard</span>
                </td>
                <td class="py-3 px-4 font-semibold text-gray-800">
                  {{ Number(prod.prix_vente).toLocaleString() }} FCFA
                </td>
                <td class="py-3 px-4">
                  <span :class="prod.stock <= prod.seuil_alerte ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700'" class="px-2.5 py-0.5 rounded-full text-xs font-semibold">
                    {{ prod.stock }} unités
                  </span>
                </td>
                <td class="py-3 px-4 text-right">
                  <button @click="deleteProduit(prod.id)" class="px-2.5 py-1 rounded-full border border-red-200 text-red-600 text-xs hover:bg-red-50">Supprimer</button>
                </td>
              </tr>
              <tr v-if="filteredProduits.length === 0">
                <td colspan="6" class="py-6 text-center text-gray-400 text-xs">Aucun produit enregistré.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- =================================================================== -->
    <!-- SECTION 3 : CATÉGORIES & VARIANTES PRODUITS (Sans stock)            -->
    <!-- =================================================================== -->
    <div v-if="mainSection === 'referentiels_produits'" class="grid grid-cols-1 md:grid-cols-2 gap-6">
      <div class="bg-white border border-gray-100 rounded-2xl p-6 shadow-sm space-y-4">
        <h2 class="font-bold text-gray-800">Catégories de Produits</h2>
        <form @submit.prevent="submitCatProduit" class="space-y-3 bg-[#FBECEF]/40 p-4 rounded-xl">
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom de la catégorie *</label>
            <input v-model="catProduitForm.nom" type="text" placeholder="Ex: Soins capillaires, Mèches" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white" required />
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Catégorie parente (optionnel)</label>
            <select v-model="catProduitForm.parent_id" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white">
              <option value="">Aucune (Catégorie principale)</option>
              <option v-for="cp in categorieProduits" :key="cp.id" :value="cp.id">{{ cp.nom }}</option>
            </select>
          </div>
          <button type="submit" :disabled="catProduitForm.processing" class="px-4 py-2 rounded-xl bg-[#7A182D] text-white text-xs font-semibold hover:bg-[#5E1122]">
            + Ajouter la catégorie produit
          </button>
        </form>

        <ul class="divide-y divide-gray-100 text-sm">
          <li v-for="cp in categorieProduits" :key="cp.id" class="py-2.5 flex justify-between items-center">
            <span class="font-medium text-gray-800">{{ cp.nom }}</span>
            <button @click="deleteCatProduit(cp.id)" class="text-xs text-red-500 hover:underline">Supprimer</button>
          </li>
        </ul>
      </div>

      <div class="bg-white border border-gray-100 rounded-2xl p-6 shadow-sm space-y-4">
        <h2 class="font-bold text-gray-800">Variantes de Produits (Prix par attribut)</h2>
        <form @submit.prevent="submitVarProduit" class="space-y-3 bg-[#FBECEF]/40 p-4 rounded-xl">
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom de la variante (Attribut) *</label>
            <input
              v-model="varProduitForm.nom"
              type="text"
              placeholder="Ex: Contenance, Teinte, Longueur"
              class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white"
              required
            />
          </div>

          <div>
            <div class="grid grid-cols-12 gap-2 text-[11px] font-semibold text-gray-600 mb-1 px-1">
              <span class="col-span-6">Valeur attribut *</span>
              <span class="col-span-5">Prix (FCFA) *</span>
              <span class="col-span-1"></span>
            </div>

            <div v-for="(val, idx) in varProduitForm.valeurs" :key="idx" class="grid grid-cols-12 gap-2 items-center mb-2">
              <input
                v-model="val.libelle"
                type="text"
                placeholder="Ex: 250 ml"
                class="col-span-6 border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs bg-white"
                required
              />
              <input
                v-model.number="val.prix_vente"
                type="number"
                min="0"
                placeholder="Prix"
                class="col-span-5 border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs bg-white"
                required
              />
              <button
                type="button"
                @click="removeValeurVarProduit(idx)"
                class="col-span-1 text-center text-gray-400 hover:text-red-500 text-xs"
              >
                ✕
              </button>
            </div>
          </div>

          <div class="flex justify-between items-center pt-1">
            <button type="button" @click="addValeurVarProduit" class="text-xs font-semibold text-[#7A182D] hover:underline">+ Ajouter une valeur d'attribut</button>
            <button type="submit" :disabled="varProduitForm.processing" class="px-4 py-2 rounded-xl bg-[#7A182D] text-white text-xs font-semibold hover:bg-[#5E1122]">Enregistrer la variante</button>
          </div>
        </form>

        <ul class="divide-y divide-gray-100 text-sm">
          <li v-for="vp in produitVariantes" :key="vp.id" class="py-3 flex justify-between items-start gap-2">
            <div>
              <span class="font-bold text-gray-800">{{ vp.nom }}</span>
              <div class="flex flex-wrap gap-1.5 mt-1">
                <span v-for="(v, i) in vp.valeurs" :key="i" class="px-2 py-0.5 rounded-full bg-gray-100 text-xs text-gray-700">
                  {{ v.libelle }} : <strong class="text-[#7A182D]">{{ Number(v.prix_vente || 0).toLocaleString() }} FCFA</strong>
                </span>
              </div>
            </div>
            <button @click="deleteVarProduit(vp.id)" class="text-xs text-red-500 hover:underline shrink-0">Supprimer</button>
          </li>
        </ul>
      </div>
    </div>

    <!-- =================================================================== -->
    <!-- MODALES                                                             -->
    <!-- =================================================================== -->

    <!-- Modale Catégorie Prestation -->
    <div v-if="showCategorieModal" class="fixed inset-0 bg-black/40 backdrop-blur-xs flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-2xl w-full max-w-md p-6 shadow-xl">
        <div class="flex justify-between items-center mb-4">
          <h3 class="text-lg font-bold text-gray-800">{{ editingCategorie ? 'Modifier la Catégorie' : 'Créer une Catégorie' }}</h3>
          <button @click="showCategorieModal = false" class="text-gray-400 hover:text-gray-600">✕</button>
        </div>
        <form @submit.prevent="submitCategorie" class="space-y-4">
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Libellé de la catégorie *</label>
            <input v-model="categorieForm.libelle" type="text" placeholder="Ex: Coiffure, Onglerie" class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm" required />
            <p v-if="categorieForm.errors.libelle" class="text-red-500 text-xs mt-1">{{ categorieForm.errors.libelle }}</p>
          </div>
          <div class="flex justify-end gap-2">
            <button type="button" @click="showCategorieModal = false" class="px-4 py-2 rounded-xl text-sm text-gray-600 hover:bg-gray-100">Annuler</button>
            <button type="submit" :disabled="categorieForm.processing" class="px-5 py-2 rounded-xl bg-[#7A182D] text-white text-sm font-semibold hover:bg-[#5E1122]">Enregistrer</button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODALE : Créer / Modifier Prestation (avec calcul automatique option/stock) -->
    <div v-if="showPrestationModal" class="fixed inset-0 bg-black/40 backdrop-blur-xs flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6 shadow-xl">
        <div class="flex justify-between items-center mb-4">
          <h3 class="text-lg font-bold text-gray-800">
            {{ editingPrestation ? 'Modifier la Prestation' : 'Créer & Paramétrer une Prestation' }}
          </h3>
          <button @click="showPrestationModal = false" class="text-gray-400 hover:text-gray-600">✕</button>
        </div>

        <div v-if="!editingPrestation" class="flex gap-5 border-b border-gray-100 mb-4">
          <button
            type="button"
            @click="createModalTab = 'infos'"
            :class="createModalTab === 'infos' ? 'border-b-2 border-[#7A182D] text-[#7A182D] font-bold' : 'text-gray-500'"
            class="pb-2 text-xs transition"
          >
            1. Informations de base *
          </button>
          <button
            type="button"
            @click="createModalTab = 'variantes'"
            :class="createModalTab === 'variantes' ? 'border-b-2 border-[#7A182D] text-[#7A182D] font-bold' : 'text-gray-500'"
            class="pb-2 text-xs transition"
          >
            2. Variantes ({{ prestationForm.variantes.length }})
          </button>
          <button
            type="button"
            @click="createModalTab = 'options'"
            :class="createModalTab === 'options' ? 'border-b-2 border-[#7A182D] text-[#7A182D] font-bold' : 'text-gray-500'"
            class="pb-2 text-xs transition"
          >
            3. Options & Stock ({{ prestationForm.options.length }})
          </button>
        </div>

        <form @submit.prevent="submitPrestation" class="space-y-4">
          <!-- ONGLET 1 : INFOS DE BASE -->
          <div v-show="createModalTab === 'infos' || editingPrestation" class="space-y-3">
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Libellé de la prestation *</label>
              <input v-model="prestationForm.libelle" type="text" placeholder="Ex: Tresses collées" class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm" required />
              <p v-if="prestationForm.errors.libelle" class="text-red-500 text-xs mt-1">{{ prestationForm.errors.libelle }}</p>
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Catégorie *</label>
              <select v-model="prestationForm.categorie_id" class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm" required>
                <option value="" disabled>Sélectionner une catégorie</option>
                <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.libelle }}</option>
              </select>
              <p v-if="prestationForm.errors.categorie_id" class="text-red-500 text-xs mt-1">{{ prestationForm.errors.categorie_id }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Prix de base (FCFA) *</label>
                <input v-model="prestationForm.prix" type="number" min="0" placeholder="Ex: 5000" class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm" required />
                <p v-if="prestationForm.errors.prix" class="text-red-500 text-xs mt-1">{{ prestationForm.errors.prix }}</p>
              </div>
              <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1">Durée de base (min) *</label>
                <input v-model="prestationForm.duree" type="number" min="1" placeholder="Ex: 60" class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm" required />
                <p v-if="prestationForm.errors.duree" class="text-red-500 text-xs mt-1">{{ prestationForm.errors.duree }}</p>
              </div>
            </div>
          </div>

          <!-- ONGLET 2 : VARIANTES À LA CRÉATION -->
          <div v-if="!editingPrestation && createModalTab === 'variantes'" class="space-y-4">
            <div v-for="(v, vIdx) in prestationForm.variantes" :key="vIdx" class="p-3.5 rounded-xl border border-gray-200 bg-gray-50/70 space-y-2.5">
              <div class="flex justify-between items-center gap-2">
                <div class="flex-1">
                  <label class="block text-[11px] font-semibold text-gray-700 mb-1">Nom de la variante *</label>
                  <input v-model="v.nom" type="text" placeholder="Ex: Longueur" class="w-full border border-gray-300 rounded-lg px-3 py-1.5 text-xs bg-white" required />
                </div>
                <button type="button" @click="removeCreateVariante(vIdx)" class="text-xs text-red-500 hover:underline mt-4">Supprimer</button>
              </div>

              <div class="grid grid-cols-12 gap-2 text-[11px] font-semibold text-gray-500 px-1">
                <span class="col-span-5">Valeur *</span>
                <span class="col-span-3">+ Prix (FCFA)</span>
                <span class="col-span-3">+ Durée (min)</span>
                <span class="col-span-1"></span>
              </div>
              <div v-for="(val, valIdx) in v.valeurs" :key="valIdx" class="grid grid-cols-12 gap-2 items-center">
                <input v-model="val.libelle" type="text" placeholder="Ex: Long" class="col-span-5 border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white" required />
                <input v-model.number="val.supp_prix" type="number" min="0" class="col-span-3 border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white" />
                <input v-model.number="val.supp_duree" type="number" min="0" class="col-span-3 border border-gray-300 rounded-lg px-2 py-1.5 text-xs bg-white" />
                <button type="button" @click="removeCreateVarianteValeur(vIdx, valIdx)" class="col-span-1 text-center text-gray-400 hover:text-red-500 text-xs">✕</button>
              </div>
              <button type="button" @click="addCreateVarianteValeur(vIdx)" class="text-xs font-semibold text-[#7A182D] hover:underline">+ Ajouter une valeur</button>
            </div>

            <button
              type="button"
              @click="addCreateVariante"
              class="px-4 py-2 rounded-xl border border-dashed border-[#7A182D]/40 text-xs font-semibold text-[#7A182D] hover:bg-[#FBECEF]/50"
            >
              + Ajouter une variante (facultatif)
            </button>
          </div>

          <!-- ONGLET 3 : OPTIONS À LA CRÉATION -->
          <div v-if="!editingPrestation && createModalTab === 'options'" class="space-y-4">
            <div v-for="(opt, oIdx) in prestationForm.options" :key="oIdx" class="p-3.5 rounded-xl border border-gray-200 bg-gray-50/70 space-y-2.5">
              <div class="grid grid-cols-12 gap-2">
                <div class="col-span-6">
                  <label class="block text-[11px] font-semibold text-gray-700 mb-1">Nom de l'option *</label>
                  <input v-model="opt.nom" type="text" placeholder="Ex: Fourniture mèches" class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs bg-white" required />
                </div>
                <div class="col-span-3">
                  <label class="block text-[11px] font-semibold text-gray-700 mb-1">Suppl. Prix (FCFA)</label>
                  <input v-model.number="opt.supp_prix" type="number" min="0" class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs bg-white" />
                </div>
                <div class="col-span-3">
                  <label class="block text-[11px] font-semibold text-gray-700 mb-1">+ Durée (min)</label>
                  <input v-model.number="opt.supp_duree" type="number" min="0" class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs bg-white" />
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <label class="flex items-center gap-2 text-xs font-medium text-gray-700">
                  <input v-model="opt.lier_stock" @change="recalculerPrixOption(opt)" type="checkbox" class="rounded text-[#7A182D]" />
                  Lier au stock produit (calcul auto prix × qté)
                </label>
                <div v-if="opt.lier_stock" class="flex flex-1 items-center gap-2">
                  <select v-model="opt.produit_id" @change="recalculerPrixOption(opt)" class="flex-1 border border-gray-300 rounded-lg px-2 py-1 text-xs bg-white" required>
                    <option value="" disabled>Choisir un produit...</option>
                    <option v-for="prod in produits" :key="prod.id" :value="prod.id">
                      {{ prod.nom }} ({{ Number(prod.prix_vente).toLocaleString() }}F • Stock: {{ prod.stock }})
                    </option>
                  </select>
                  <input
                    v-model.number="opt.quantite_stock"
                    @input="recalculerPrixOption(opt)"
                    type="number"
                    min="1"
                    placeholder="Qté"
                    class="w-16 border border-gray-300 rounded-lg px-2 py-1 text-xs bg-white"
                    required
                  />
                </div>
                <button type="button" @click="removeCreateOption(oIdx)" class="text-xs text-red-500 hover:underline">Supprimer</button>
              </div>
            </div>

            <button
              type="button"
              @click="addCreateOption"
              class="px-4 py-2 rounded-xl border border-dashed border-[#7A182D]/40 text-xs font-semibold text-[#7A182D] hover:bg-[#FBECEF]/50"
            >
              + Ajouter une option (facultatif)
            </button>
          </div>

          <div class="flex justify-end gap-2 pt-3 border-t border-gray-100">
            <button type="button" @click="showPrestationModal = false" class="px-4 py-2 rounded-xl text-sm text-gray-600 hover:bg-gray-100">Annuler</button>
            <button type="submit" :disabled="prestationForm.processing" class="px-5 py-2 rounded-xl bg-[#7A182D] text-white text-sm font-semibold hover:bg-[#5E1122]">
              Enregistrer la prestation
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODALE : Ajouter un Produit (Le stock est saisi uniquement ici) -->
    <div v-if="showProduitModal" class="fixed inset-0 bg-black/40 backdrop-blur-xs flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-2xl w-full max-w-lg p-6 shadow-xl">
        <div class="flex justify-between items-center mb-4">
          <h3 class="text-lg font-bold text-gray-800">Ajouter un Produit</h3>
          <button @click="showProduitModal = false" class="text-gray-400 hover:text-gray-600">✕</button>
        </div>
        <form @submit.prevent="submitProduit" class="space-y-3">
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Nom du produit *</label>
            <input v-model="produitForm.nom" type="text" placeholder="Ex: Huile de ricin pure" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm" required />
            <p v-if="produitForm.errors.nom" class="text-red-500 text-xs mt-1">{{ produitForm.errors.nom }}</p>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Catégorie produit</label>
              <select v-model="produitForm.categorie_produit_id" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm">
                <option value="">Aucune</option>
                <option v-for="cp in categorieProduits" :key="cp.id" :value="cp.id">{{ cp.nom }}</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Type de variante</label>
              <select
                v-model="produitForm.variant_id"
                @change="produitForm.variant_valeur = ''"
                class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm"
              >
                <option value="">Aucune variante</option>
                <option v-for="vp in produitVariantes" :key="vp.id" :value="vp.id">{{ vp.nom }}</option>
              </select>
            </div>
          </div>

          <div v-if="selectedProduitVariante" class="p-3 rounded-xl bg-[#FBECEF]/60 border border-[#7A182D]/20">
            <label class="block text-xs font-bold text-[#7A182D] mb-1">
              Choisir la valeur de "{{ selectedProduitVariante.nom }}" *
            </label>
            <select
              v-model="produitForm.variant_valeur"
              @change="onSelectVariantValeur"
              class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm bg-white"
              required
            >
              <option value="" disabled>-- Sélectionner une valeur --</option>
              <option v-for="(val, i) in selectedProduitVariante.valeurs" :key="i" :value="val.libelle">
                {{ val.libelle }} — {{ Number(val.prix_vente || 0).toLocaleString() }} FCFA
              </option>
            </select>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Prix d'achat (FCFA)</label>
              <input v-model.number="produitForm.prix_achat" type="number" min="0" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Prix de vente (FCFA) *</label>
              <input v-model.number="produitForm.prix_vente" type="number" min="0" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm" required />
            </div>
          </div>

          <div class="grid grid-cols-3 gap-3">
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Stock initial *</label>
              <input v-model.number="produitForm.stock" type="number" min="0" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm" required />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Seuil alerte</label>
              <input v-model.number="produitForm.seuil_alerte" type="number" min="0" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Type d'usage</label>
              <select v-model="produitForm.type_usage" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm">
                <option value="vente">Vente</option>
                <option value="cabine">Cabine</option>
                <option value="mixte">Mixte</option>
              </select>
            </div>
          </div>

          <div class="flex justify-end gap-2 pt-2">
            <button type="button" @click="showProduitModal = false" class="px-4 py-2 rounded-xl text-sm text-gray-600 hover:bg-gray-100">Annuler</button>
            <button type="submit" :disabled="produitForm.processing" class="px-5 py-2 rounded-xl bg-[#7A182D] text-white text-sm font-semibold hover:bg-[#5E1122]">Enregistrer</button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODALE : Paramétrage avancé d'une prestation déjà enregistrée + Simulateur -->
    <div v-if="paramPrestation" class="fixed inset-0 bg-black/40 backdrop-blur-xs flex items-center justify-center z-50 p-4">
      <div class="bg-white rounded-2xl w-full max-w-3xl max-h-[90vh] overflow-y-auto p-6 shadow-xl">
        <div class="flex justify-between items-start border-b border-gray-100 pb-4 mb-4">
          <div>
            <span class="text-xs font-semibold uppercase tracking-wider text-[#7A182D]">Paramétrage de la prestation</span>
            <h3 class="text-lg font-bold text-gray-800">{{ paramPrestation.libelle }}</h3>
          </div>
          <button @click="paramPrestationId = null" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
        </div>

        <!-- Simulateur de calcul dynamique -->
        <div class="mb-5 p-4 rounded-xl bg-[#FBECEF]/60 border border-[#7A182D]/20">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <span class="text-xs font-bold uppercase text-[#7A182D]">Simulateur de tarif & durée (Aperçu client)</span>
            <div class="text-sm font-bold text-gray-900">
              Total calculé : <span class="text-[#7A182D] text-base">{{ prixSimule.toLocaleString() }} FCFA</span>
              <span class="ml-2 text-xs font-normal text-gray-600">({{ dureeSimulee }} min)</span>
            </div>
          </div>

          <div class="space-y-3 text-xs">
            <div v-if="(paramPrestation.variantes || []).filter(x => x.est_actif).length" class="flex flex-wrap gap-3">
              <div v-for="v in paramPrestation.variantes.filter(x => x.est_actif)" :key="v.id">
                <label class="block text-[11px] font-semibold text-gray-700 mb-1">{{ v.nom }}</label>
                <select v-model="simVariantesSelection[v.id]" class="border border-gray-300 rounded-lg px-2.5 py-1.5 bg-white">
                  <option :value="null">Standard (+0 FCFA)</option>
                  <option v-for="(val, i) in v.valeurs" :key="i" :value="val">
                    {{ val.libelle }} (+{{ val.supp_prix }} FCFA / +{{ val.supp_duree }} min)
                  </option>
                </select>
              </div>
            </div>

            <div v-if="paramPrestation.options?.length" class="flex flex-wrap gap-2 pt-1">
              <label v-for="opt in paramPrestation.options" :key="opt.id" class="flex items-center gap-1.5 bg-white px-2.5 py-1.5 rounded-lg border border-gray-200 cursor-pointer">
                <input type="checkbox" :value="opt.id" v-model="simOptionIds" class="rounded text-[#7A182D]" />
                <span>{{ opt.nom }} (+{{ getOptionPrix(opt).toLocaleString() }}F)</span>
              </label>
            </div>
          </div>
        </div>

        <!-- Onglets Variantes / Options -->
        <div class="flex gap-6 border-b border-gray-100 mb-5">
          <button
            @click="activeTab = 'variantes'"
            :class="activeTab === 'variantes' ? 'border-b-2 border-[#7A182D] text-[#7A182D] font-bold' : 'text-gray-500'"
            class="pb-2.5 text-sm transition"
          >
            Variantes ({{ paramPrestation.variantes?.length || 0 }})
          </button>
          <button
            @click="activeTab = 'options'"
            :class="activeTab === 'options' ? 'border-b-2 border-[#7A182D] text-[#7A182D] font-bold' : 'text-gray-500'"
            class="pb-2.5 text-sm transition"
          >
            Options & Stock lié ({{ paramPrestation.options?.length || 0 }})
          </button>
        </div>

        <!-- ONGLET 1 : VARIANTES -->
        <div v-if="activeTab === 'variantes'" class="space-y-5">
          <div v-if="paramPrestation.variantes?.length" class="space-y-2">
            <div v-for="v in paramPrestation.variantes" :key="v.id" class="flex items-center justify-between p-3 rounded-xl bg-gray-50 border border-gray-200 text-sm">
              <div>
                <div class="flex items-center gap-2">
                  <span class="font-bold text-gray-800">{{ v.nom }} :</span>
                  <span
                    :class="v.est_actif ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600'"
                    class="px-2 py-0.5 rounded-full text-[11px] font-medium"
                  >
                    {{ v.est_actif ? 'Actif' : 'Inactif' }}
                  </span>
                </div>
                <span class="text-xs text-gray-600">
                  {{ v.valeurs?.map(val => `${val.libelle} (+${val.supp_prix} FCFA / +${val.supp_duree} min)`).join(' • ') }}
                </span>
              </div>
              <div class="flex items-center gap-2">
                <button @click="toggleVariante(v)" class="px-2.5 py-1 rounded-full border text-xs hover:bg-white">
                  {{ v.est_actif ? 'Désactiver' : 'Activer' }}
                </button>
                <button @click="deleteVariante(v)" class="px-2.5 py-1 rounded-full border border-red-200 text-xs text-red-600 hover:bg-red-50">Supprimer</button>
              </div>
            </div>
          </div>

          <form @submit.prevent="submitVariante" class="p-4 rounded-xl border border-gray-200 space-y-3">
            <h4 class="text-xs font-bold uppercase text-gray-700">+ Ajouter une variante</h4>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Nom du groupe de variante *</label>
              <input v-model="varianteForm.nom" type="text" placeholder="Ex: Longueur de cheveux" class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm" required />
            </div>

            <div>
              <div class="grid grid-cols-12 gap-2 text-[11px] font-semibold text-gray-500 mb-1 px-1">
                <span class="col-span-5">Valeur *</span>
                <span class="col-span-3">Suppl. Prix (FCFA)</span>
                <span class="col-span-3">Suppl. Durée (min)</span>
                <span class="col-span-1"></span>
              </div>
              <div v-for="(val, idx) in varianteForm.valeurs" :key="idx" class="grid grid-cols-12 gap-2 items-center mb-2">
                <input v-model="val.libelle" type="text" placeholder="Ex: Long" class="col-span-5 border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs" required />
                <input v-model.number="val.supp_prix" type="number" min="0" class="col-span-3 border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs" />
                <input v-model.number="val.supp_duree" type="number" min="0" class="col-span-3 border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs" />
                <button type="button" @click="removeValeurVariante(idx)" class="col-span-1 text-center text-gray-400 hover:text-red-500 text-xs">✕</button>
              </div>
            </div>

            <div class="flex justify-between items-center pt-2">
              <button type="button" @click="addValeurVariante" class="text-xs font-semibold text-[#7A182D] hover:underline">+ Ajouter une valeur</button>
              <button type="submit" :disabled="varianteForm.processing" class="px-4 py-2 rounded-xl bg-[#7A182D] text-white text-xs font-semibold hover:bg-[#5E1122]">Enregistrer la variante</button>
            </div>
          </form>
        </div>

        <!-- ONGLET 2 : OPTIONS (Calcul auto à partir du produit & stock consommé) -->
        <div v-if="activeTab === 'options'" class="space-y-5">
          <div v-if="paramPrestation.options?.length" class="space-y-2">
            <div v-for="opt in paramPrestation.options" :key="opt.id" class="flex items-center justify-between p-3 rounded-xl bg-gray-50 border border-gray-200 text-sm">
              <div>
                <span class="font-bold text-gray-800">{{ opt.nom }}</span>
                <span class="ml-2 text-xs text-gray-600">(+{{ getOptionPrix(opt).toLocaleString() }} FCFA • +{{ opt.supp_duree }} min)</span>
                <span v-if="opt.lier_stock && opt.produit" class="ml-2 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px]">
                  Stock lié : {{ opt.produit.nom }} ({{ Number(opt.produit.prix_vente).toLocaleString() }}F × {{ opt.quantite_stock }})
                </span>
              </div>
              <button @click="deleteOption(opt)" class="px-2.5 py-1 rounded-full border border-red-200 text-xs text-red-600 hover:bg-red-50">Supprimer</button>
            </div>
          </div>

          <form @submit.prevent="submitOption" class="p-4 rounded-xl border border-gray-200 space-y-3">
            <h4 class="text-xs font-bold uppercase text-gray-700">+ Ajouter une option</h4>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
              <div class="md:col-span-6">
                <label class="block text-xs font-semibold text-gray-700 mb-1">Nom de l'option *</label>
                <input v-model="optionForm.nom" type="text" placeholder="Ex: Fourniture mèches" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs" required />
              </div>
              <div class="md:col-span-3">
                <label class="block text-xs font-semibold text-gray-700 mb-1">
                  {{ optionForm.lier_stock ? 'Prix calculé (FCFA)' : 'Suppl. Prix (FCFA)' }}
                </label>
                <input v-model.number="optionForm.supp_prix" type="number" min="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs" />
              </div>
              <div class="md:col-span-3">
                <label class="block text-xs font-semibold text-gray-700 mb-1">Suppl. Durée (min)</label>
                <input v-model.number="optionForm.supp_duree" type="number" min="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs" />
              </div>
            </div>

            <div class="space-y-2 pt-1">
              <label class="flex items-center gap-2 text-xs font-semibold text-gray-700">
                <input v-model="optionForm.lier_stock" @change="recalculerPrixOption(optionForm)" type="checkbox" class="rounded text-[#7A182D]" />
                Lier au stock produit (calcul automatique : prix unitaire × quantité utilisée)
              </label>
              <div v-if="optionForm.lier_stock" class="grid grid-cols-12 gap-2 items-end">
                <div class="col-span-8">
                  <label class="block text-[11px] font-semibold text-gray-600 mb-1">Produit consommé *</label>
                  <select v-model="optionForm.produit_id" @change="recalculerPrixOption(optionForm)" class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs" required>
                    <option value="" disabled>Choisir un produit...</option>
                    <option v-for="prod in produits" :key="prod.id" :value="prod.id">
                      {{ prod.nom }} ({{ Number(prod.prix_vente).toLocaleString() }} FCFA • Stock : {{ prod.stock }})
                    </option>
                  </select>
                </div>
                <div class="col-span-4">
                  <label class="block text-[11px] font-semibold text-gray-600 mb-1">Quantité utilisée *</label>
                  <input
                    v-model.number="optionForm.quantite_stock"
                    @input="recalculerPrixOption(optionForm)"
                    type="number"
                    min="1"
                    class="w-full border border-gray-300 rounded-lg px-2.5 py-1.5 text-xs"
                    required
                  />
                </div>
              </div>
            </div>

            <div class="flex justify-end pt-2">
              <button type="submit" :disabled="optionForm.processing" class="px-4 py-2 rounded-xl bg-[#7A182D] text-white text-xs font-semibold hover:bg-[#5E1122]">Enregistrer l'option</button>
            </div>
          </form>
        </div>

        <div class="flex justify-end border-t border-gray-100 pt-4 mt-6">
          <button
            @click="paramPrestationId = null"
            class="px-5 py-2 rounded-xl bg-gray-100 text-gray-700 text-sm font-medium hover:bg-gray-200"
          >
            Terminer
          </button>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>