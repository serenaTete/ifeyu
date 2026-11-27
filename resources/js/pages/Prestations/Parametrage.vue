<script setup>
import { ref } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import VotreDashboardLayout from '@/Layouts/VotreDashboardLayout.vue'; // <-- Adaptez ce nom
import VariantesManager from '@/Components/Prestations/VariantesManager.vue';
import OptionsManager from '@/Components/Prestations/OptionsManager.vue';

const props = defineProps({
    prestation: { type: Object, default: null },
    categories: Array,
    produits: Array,
});

const onglet = ref('variantes');

const form = useForm({
    categorie_id: props.prestation?.categorie_id ?? '',
    libelle: props.prestation?.libelle ?? '',
    prix: props.prestation?.prix ?? 0,
    duree: props.prestation?.duree ?? 60,
    description: props.prestation?.description ?? '',
    statut: props.prestation?.statut ?? 'actif',
    variantes: props.prestation?.variantes ?? [],
    options: props.prestation?.options ?? [],
});

const enregistrer = () => {
    if (props.prestation) {
        form.put(route('prestations.update', props.prestation.id));
    } else {
        form.post(route('prestations.store'));
    }
};
</script>

<template>
    <VotreDashboardLayout>
        <div class="space-y-6 p-6">
            <div class="flex items-center justify-between">
                <h1 class="text-xl font-bold text-gray-900">
                    {{ prestation ? `Paramétrer : ${prestation.libelle}` : 'Nouvelle prestation' }}
                </h1>
                <Link :href="route('prestations.index')" class="text-sm text-gray-500 hover:text-[#881337]">
                    ← Retour à la liste
                </Link>
            </div>

            <!-- Détails principaux -->
            <div class="grid grid-cols-1 gap-4 rounded-2xl bg-white p-6 shadow-sm md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-semibold">Libellé *</label>
                    <input v-model="form.libelle" type="text" class="w-full rounded-xl border-gray-200 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold">Catégorie *</label>
                    <select v-model="form.categorie_id" class="w-full rounded-xl border-gray-200 text-sm">
                        <option value="" disabled>Sélectionner...</option>
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.nom }}</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold">Prix de base (FCFA) *</label>
                    <input v-model.number="form.prix" type="number" class="w-full rounded-xl border-gray-200 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold">Durée (min) *</label>
                    <input v-model.number="form.duree" type="number" class="w-full rounded-xl border-gray-200 text-sm" />
                </div>
            </div>

            <!-- Onglets Variantes & Options -->
            <div class="rounded-2xl bg-white p-6 shadow-sm">
                <div class="mb-4 flex gap-6 border-b border-gray-100">
                    <button
                        type="button"
                        @click="onglet = 'variantes'"
                        :class="onglet === 'variantes' ? 'border-b-2 border-[#881337] font-semibold text-[#881337]' : 'text-gray-500'"
                        class="pb-2 text-sm"
                    >
                        Variantes ({{ form.variantes.length }})
                    </button>
                    <button
                        type="button"
                        @click="onglet = 'options'"
                        :class="onglet === 'options' ? 'border-b-2 border-[#881337] font-semibold text-[#881337]' : 'text-gray-500'"
                        class="pb-2 text-sm"
                    >
                        Options & Stock ({{ form.options.length }})
                    </button>
                </div>

                <VariantesManager v-if="onglet === 'variantes'" v-model="form.variantes" />
                <OptionsManager v-if="onglet === 'options'" v-model="form.options" :produits="produits" />

                <div class="mt-6 flex justify-end border-t border-gray-100 pt-4">
                    <button
                        type="button"
                        @click="enregistrer"
                        :disabled="form.processing"
                        class="rounded-xl bg-[#881337] px-6 py-2.5 text-sm font-semibold text-white hover:bg-[#700f2d]"
                    >
                        Enregistrer la prestation
                    </button>
                </div>
            </div>
        </div>
    </VotreDashboardLayout>
</template>