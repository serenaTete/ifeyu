<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const props = defineProps({
  praticiennes: { type: Array, default: () => [] },
  categories: { type: Array, default: () => [] },
});

const searchQuery = ref('');

// Filtrage connecté à la barre de recherche du Layout
const praticiennesFiltrees = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return props.praticiennes;

  return props.praticiennes.filter(
    (p) =>
      p.nom.toLowerCase().includes(q) ||
      p.prenom.toLowerCase().includes(q) ||
      (p.role && p.role.toLowerCase().includes(q)) ||
      (p.telephone && p.telephone.includes(q)) ||
      (p.categories || []).some((c) => c.libelle.toLowerCase().includes(q))
  );
});

const categoriesFiltrees = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return props.categories;
  return props.categories.filter((c) => c.libelle.toLowerCase().includes(q));
});

// --- ÉTATS DES MODALES ---
const showPraticienneModal = ref(false);
const isEditingPraticienne = ref(false);
const editingPraticienne = ref(null);

const showCategorieModal = ref(false);
const selectedCategorie = ref(null);

// --- FORMULAIRE OPTION 1 & 2 (Création / Édition Praticienne) ---
const praticienneForm = useForm({
  nom: '',
  prenom: '',
  telephone: '',
  role: 'Praticienne polyvalente',
  statut: 'actif',
  categorie_ids: [],
});

const openCreatePraticienne = () => {
  isEditingPraticienne.value = false;
  editingPraticienne.value = null;
  praticienneForm.reset();
  praticienneForm.clearErrors();
  showPraticienneModal.value = true;
};

const openEditPraticienne = (praticienne) => {
  isEditingPraticienne.value = true;
  editingPraticienne.value = praticienne;
  praticienneForm.clearErrors();
  praticienneForm.nom = praticienne.nom;
  praticienneForm.prenom = praticienne.prenom;
  praticienneForm.telephone = praticienne.telephone ?? '';
  praticienneForm.role = praticienne.role;
  praticienneForm.statut = praticienne.statut;
  praticienneForm.categorie_ids = (praticienne.categories || []).map((c) => c.id);
  showPraticienneModal.value = true;
};

const alertesRetraitCategories = computed(() => {
  if (!isEditingPraticienne.value || !editingPraticienne.value) return [];

  const anciennesIds = (editingPraticienne.value.categories || []).map((c) => c.id);
  const retireesIds = anciennesIds.filter((id) => !praticienneForm.categorie_ids.includes(id));

  if (retireesIds.length === 0) return [];

  const creneauxFuturs = editingPraticienne.value.creneaux || [];
  const alertes = [];

  retireesIds.forEach((catId) => {
    const nbRdv = creneauxFuturs.filter((cr) => cr.prestation?.categorie_id === catId).length;
    if (nbRdv > 0) {
      const cat = props.categories.find((c) => c.id === catId);
      alertes.push({
        categorie: cat?.libelle || 'Catégorie',
        count: nbRdv,
      });
    }
  });

  return alertes;
});

const submitPraticienne = () => {
  if (isEditingPraticienne.value && editingPraticienne.value) {
    praticienneForm.put(`/praticiennes/${editingPraticienne.value.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        showPraticienneModal.value = false;
      },
    });
  } else {
    praticienneForm.post('/praticiennes', {
      preserveScroll: true,
      onSuccess: () => {
        showPraticienneModal.value = false;
        praticienneForm.reset();
      },
    });
  }
};

const deletePraticienne = (praticienne) => {
  if (confirm(`Supprimer ${praticienne.prenom} ${praticienne.nom} ?`)) {
    router.delete(`/praticiennes/${praticienne.id}`, {
      preserveScroll: true,
    });
  }
};

// --- FORMULAIRE OPTION 3 (Affectation groupée depuis une Catégorie) ---
const categorieTeamForm = useForm({
  praticienne_ids: [],
});

const openCategorieTeamModal = (categorie) => {
  selectedCategorie.value = categorie;
  categorieTeamForm.clearErrors();
  categorieTeamForm.praticienne_ids = (categorie.praticiennes || []).map((p) => p.id);
  showCategorieModal.value = true;
};

const submitCategorieTeam = () => {
  if (!selectedCategorie.value) return;

  categorieTeamForm.put(`/categories/${selectedCategorie.value.id}/praticiennes`, {
    preserveScroll: true,
    onSuccess: () => {
      showCategorieModal.value = false;
    },
  });
};

const statutBadgeClass = (statut) => {
  if (statut === 'actif') return 'bg-emerald-100 text-emerald-700';
  if (statut === 'en_conge') return 'bg-amber-100 text-amber-700';
  return 'bg-gray-100 text-gray-600';
};

const statutLabel = (statut) => {
  if (statut === 'actif') return 'Actif';
  if (statut === 'en_conge') return 'En congé';
  return 'Inactif';
};
</script>

<template>
  <AdminLayout
    search-placeholder="Rechercher une praticienne, un rôle ou une catégorie..."
    @search="searchQuery = $event"
  >
    <div class="space-y-8">
      <!-- Messages flash -->
      <div
        v-if="$page.props.flash?.success"
        class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm"
      >
        {{ $page.props.flash.success }}
      </div>

      <div
        v-if="$page.props.errors?.delete"
        class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm"
      >
        {{ $page.props.errors.delete }}
      </div>

      <!-- SECTION A : ÉQUIPE DES PRATICIENNES (OPTIONS 1 & 2) -->
      <section class="bg-white shadow-sm rounded-2xl border border-gray-200/80 overflow-hidden">
        <div class="px-6 py-5 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <h1 class="text-xl font-bold text-gray-900">Staff & Habilitations</h1>
            <p class="text-sm text-gray-500 mt-0.5">
              Gérez les praticiennes du salon et les catégories de soins qu'elles sont habilitées à réaliser.
            </p>
          </div>

          <button
            type="button"
            @click="openCreatePraticienne"
            class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-[#7A182D] text-white text-sm font-medium hover:bg-[#5E1122] transition shadow-sm"
          >
            + Ajouter une praticienne
          </button>
        </div>

        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-[#FAF7F8] text-gray-600 uppercase text-xs font-semibold">
              <tr>
                <th class="px-6 py-3.5 text-left">Praticienne</th>
                <th class="px-6 py-3.5 text-left">Poste / Rôle</th>
                <th class="px-6 py-3.5 text-left">Statut</th>
                <th class="px-6 py-3.5 text-left">Catégories maîtrisées</th>
                <th class="px-6 py-3.5 text-right">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white">
              <tr v-for="prat in praticiennesFiltrees" :key="prat.id" class="hover:bg-[#FAF7F8]/60">
                <td class="px-6 py-4 whitespace-nowrap">
                  <div class="font-semibold text-gray-900">{{ prat.prenom }} {{ prat.nom }}</div>
                  <div class="text-xs text-gray-500">{{ prat.telephone || 'Aucun téléphone' }}</div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-gray-700">
                  {{ prat.role }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap">
                  <span
                    :class="statutBadgeClass(prat.statut)"
                    class="px-2.5 py-1 rounded-full text-xs font-medium"
                  >
                    {{ statutLabel(prat.statut) }}
                  </span>
                </td>
                <td class="px-6 py-4">
                  <div class="flex flex-wrap gap-1.5">
                    <span
                      v-for="cat in prat.categories"
                      :key="cat.id"
                      class="px-2.5 py-0.5 rounded-md bg-[#7A182D]/10 text-[#7A182D] border border-[#7A182D]/20 text-xs font-medium"
                    >
                      {{ cat.libelle }}
                    </span>
                    <span v-if="!prat.categories?.length" class="text-xs text-gray-400 italic">
                      Aucune catégorie affectée
                    </span>
                  </div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-right space-x-2">
                  <button
                    type="button"
                    @click="openEditPraticienne(prat)"
                    class="px-3 py-1.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-100 text-xs font-medium"
                  >
                    Modifier / Habilitations
                  </button>
                  <button
                    type="button"
                    @click="deletePraticienne(prat)"
                    class="px-3 py-1.5 rounded-lg border border-red-200 text-red-600 hover:bg-red-50 text-xs font-medium"
                  >
                    Supprimer
                  </button>
                </td>
              </tr>
              <tr v-if="praticiennesFiltrees.length === 0">
                <td colspan="5" class="px-6 py-10 text-center text-gray-400">
                  Aucune praticienne trouvée.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- SECTION B : AFFECTATION GROUPÉE PAR CATÉGORIE (OPTION 3) -->
      <section class="bg-white shadow-sm rounded-2xl border border-gray-200/80 p-6">
        <div class="mb-5">
          <h2 class="text-lg font-bold text-gray-900">Affectation rapide par catégorie de soins</h2>
          <p class="text-sm text-gray-500">
            Assignez d'un seul coup toutes les praticiennes qualifiées lorsqu'une nouvelle catégorie est créée.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div
            v-for="cat in categoriesFiltrees"
            :key="cat.id"
            class="border border-gray-200 rounded-xl p-4 flex flex-col justify-between hover:border-[#7A182D]/40 transition bg-[#FAF7F8]/40"
          >
            <div>
              <div class="flex items-center justify-between">
                <h3 class="font-semibold text-gray-900">{{ cat.libelle }}</h3>
                <span class="text-xs px-2.5 py-0.5 rounded-full bg-[#7A182D]/10 text-[#7A182D] font-semibold">
                  {{ cat.praticiennes?.length || 0 }} habilitée(s)
                </span>
              </div>

              <div class="mt-3 flex flex-wrap gap-1.5">
                <span
                  v-for="p in cat.praticiennes"
                  :key="p.id"
                  class="text-xs px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-100"
                >
                  {{ p.prenom }} {{ p.nom }}
                </span>
                <span v-if="!cat.praticiennes?.length" class="text-xs text-amber-600">
                  Aucune praticienne affectée à ce pôle
                </span>
              </div>
            </div>

            <button
              type="button"
              @click="openCategorieTeamModal(cat)"
              class="mt-4 w-full py-2 px-3 rounded-lg bg-white hover:bg-[#7A182D] text-gray-800 hover:text-white border border-gray-200 text-xs font-medium transition"
            >
              Gérer l'équipe habilitée
            </button>
          </div>
        </div>
      </section>
    </div>

    <!-- MODALE OPTIONS 1 & 2 : CRÉATION / MODIFICATION PRATICIENNE -->
    <div
      v-if="showPraticienneModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
    >
      <div class="bg-white rounded-2xl shadow-xl max-w-lg w-full overflow-hidden">
        <div class="px-6 py-4 bg-[#7A182D] text-white flex items-center justify-between">
          <h3 class="text-base font-semibold">
            {{ isEditingPraticienne ? 'Modifier la praticienne & ses habilitations' : 'Nouvelle praticienne' }}
          </h3>
          <button @click="showPraticienneModal = false" class="text-white/80 hover:text-white text-xl">
            &times;
          </button>
        </div>

        <form @submit.prevent="submitPraticienne" class="p-6 space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-medium text-gray-700 mb-1">Prénom *</label>
              <input v-model="praticienneForm.prenom" type="text" class="w-full rounded-lg border-gray-300 text-sm" required />
              <p v-if="praticienneForm.errors.prenom" class="text-xs text-red-600 mt-1">{{ praticienneForm.errors.prenom }}</p>
            </div>

            <div>
              <label class="block text-xs font-medium text-gray-700 mb-1">Nom *</label>
              <input v-model="praticienneForm.nom" type="text" class="w-full rounded-lg border-gray-300 text-sm" required />
              <p v-if="praticienneForm.errors.nom" class="text-xs text-red-600 mt-1">{{ praticienneForm.errors.nom }}</p>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-medium text-gray-700 mb-1">Téléphone</label>
              <input v-model="praticienneForm.telephone" type="text" placeholder="Ex: 699814992" class="w-full rounded-lg border-gray-300 text-sm" />
            </div>

            <div>
              <label class="block text-xs font-medium text-gray-700 mb-1">Statut *</label>
              <select v-model="praticienneForm.statut" class="w-full rounded-lg border-gray-300 text-sm">
                <option value="actif">Actif (Disponible au planning)</option>
                <option value="en_conge">En congé</option>
                <option value="inactif">Inactif</option>
              </select>
            </div>
          </div>

          <div>
            <label class="block text-xs font-medium text-gray-700 mb-1">Poste / Spécialité principale *</label>
            <input v-model="praticienneForm.role" type="text" class="w-full rounded-lg border-gray-300 text-sm" required />
          </div>

          <div>
            <label class="block text-xs font-medium text-gray-700 mb-2">
              Catégories de soins habilitées *
            </label>
            <div class="grid grid-cols-2 gap-2 max-h-44 overflow-y-auto p-3 rounded-lg border border-gray-200 bg-[#FAF7F8]">
              <label
                v-for="cat in categories"
                :key="cat.id"
                class="flex items-center space-x-2 text-sm text-gray-800 cursor-pointer"
              >
                <input
                  type="checkbox"
                  :value="cat.id"
                  v-model="praticienneForm.categorie_ids"
                  class="rounded border-gray-300 text-[#7A182D] focus:ring-[#7A182D]"
                />
                <span>{{ cat.libelle }}</span>
              </label>
            </div>
            <p v-if="praticienneForm.errors.categorie_ids" class="text-xs text-red-600 mt-1">
              {{ praticienneForm.errors.categorie_ids }}
            </p>
          </div>

          <div
            v-if="alertesRetraitCategories.length > 0"
            class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs space-y-1"
          >
            <p class="font-semibold">Attention — Rendez-vous à venir détectés :</p>
            <ul class="list-disc pl-4">
              <li v-for="(al, idx) in alertesRetraitCategories" :key="idx">
                <strong>{{ al.categorie }}</strong> : {{ al.count }} rendez-vous futur(s) déjà planifié(s).
              </li>
            </ul>
          </div>

          <!-- Affichage global des éventuelles erreurs de validation -->
          <div
            v-if="Object.keys(praticienneForm.errors).length > 0"
            class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs space-y-1"
          >
            <p v-for="(err, field) in praticienneForm.errors" :key="field">{{ err }}</p>
          </div>

          <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
            <button
              type="button"
              @click="showPraticienneModal = false"
              class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm"
            >
              Annuler
            </button>
            <button
              type="submit"
              :disabled="praticienneForm.processing"
              class="px-5 py-2 rounded-lg bg-[#7A182D] text-white text-sm font-medium hover:bg-[#5E1122] disabled:opacity-50"
            >
              {{ isEditingPraticienne ? 'Mettre à jour' : 'Enregistrer' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- MODALE OPTION 3 : AFFECTATION GROUPÉE DEPUIS UNE CATÉGORIE -->
    <div
      v-if="showCategorieModal && selectedCategorie"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
    >
      <div class="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-[#7A182D] text-white flex items-center justify-between">
          <div>
            <h3 class="text-base font-semibold">Équipe habilitée : {{ selectedCategorie.libelle }}</h3>
            <p class="text-xs text-white/80">Cochez les praticiennes autorisées</p>
          </div>
          <button @click="showCategorieModal = false" class="text-white/80 hover:text-white text-xl">
            &times;
          </button>
        </div>

        <form @submit.prevent="submitCategorieTeam" class="p-6 space-y-4">
          <div class="space-y-2 max-h-64 overflow-y-auto">
            <label
              v-for="prat in praticiennes"
              :key="prat.id"
              class="flex items-center justify-between p-2.5 rounded-lg border border-gray-200 hover:bg-[#FAF7F8] cursor-pointer"
            >
              <div class="flex items-center space-x-3">
                <input
                  type="checkbox"
                  :value="prat.id"
                  v-model="categorieTeamForm.praticienne_ids"
                  class="rounded border-gray-300 text-[#7A182D] focus:ring-[#7A182D]"
                />
                <div>
                  <div class="text-sm font-medium text-gray-900">{{ prat.prenom }} {{ prat.nom }}</div>
                  <div class="text-xs text-gray-500">{{ prat.role }}</div>
                </div>
              </div>
              <span :class="statutBadgeClass(prat.statut)" class="text-[11px] px-2 py-0.5 rounded-full">
                {{ statutLabel(prat.statut) }}
              </span>
            </label>
          </div>

          <div class="pt-3 border-t border-gray-100 flex justify-end gap-2">
            <button
              type="button"
              @click="showCategorieModal = false"
              class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm"
            >
              Annuler
            </button>
            <button
              type="submit"
              :disabled="categorieTeamForm.processing"
              class="px-5 py-2 rounded-lg bg-[#7A182D] text-white text-sm font-medium hover:bg-[#5E1122] disabled:opacity-50"
            >
              Enregistrer l'équipe
            </button>
          </div>
        </form>
      </div>
    </div>
  </AdminLayout>
</template>