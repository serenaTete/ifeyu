<script setup>
const variantes = defineModel({ type: Array, default: () => [] });

const ajouterVariante = () => {
    variantes.value.push({
        id: null,
        nom: '',
        est_actif: true,
        valeurs: [{ libelle: 'Court', supp_prix: 0, supp_duree: 0 }],
    });
};

const ajouterValeur = (vIndex) => {
    variantes.value[vIndex].valeurs.push({ libelle: '', supp_prix: 0, supp_duree: 0 });
};

const supprimerValeur = (vIndex, valIndex) => {
    variantes.value[vIndex].valeurs.splice(valIndex, 1);
};

const supprimerVariante = (index) => {
    variantes.value.splice(index, 1);
};
</script>

<template>
    <div class="space-y-4">
        <div
            v-for="(variante, vIndex) in variantes"
            :key="vIndex"
            class="rounded-xl border border-gray-200 bg-[#fdf8f8]/70 p-4"
        >
            <div class="mb-3 flex items-center justify-between gap-3">
                <input
                    v-model="variante.nom"
                    type="text"
                    placeholder="Nom du groupe (ex: Longueur)"
                    class="flex-1 rounded-lg border-gray-200 text-sm font-medium focus:border-[#881337] focus:ring-[#881337]"
                />
                <label class="flex items-center gap-1.5 text-xs text-gray-600">
                    <input v-model="variante.est_actif" type="checkbox" class="rounded text-[#881337]" />
                    Actif
                </label>
                <button type="button" @click="supprimerVariante(vIndex)" class="text-xs text-red-500 hover:underline">
                    Supprimer
                </button>
            </div>

            <div class="space-y-2">
                <div
                    v-for="(val, valIndex) in variante.valeurs"
                    :key="valIndex"
                    class="grid grid-cols-12 items-center gap-2"
                >
                    <input
                        v-model="val.libelle"
                        type="text"
                        placeholder="Valeur (ex: Mi-long)"
                        class="col-span-5 rounded-lg border-gray-200 text-xs"
                    />
                    <div class="col-span-3 flex items-center gap-1">
                        <span class="text-xs text-gray-400">+</span>
                        <input
                            v-model.number="val.supp_prix"
                            type="number"
                            placeholder="FCFA"
                            class="w-full rounded-lg border-gray-200 text-xs"
                        />
                    </div>
                    <div class="col-span-3 flex items-center gap-1">
                        <span class="text-xs text-gray-400">+</span>
                        <input
                            v-model.number="val.supp_duree"
                            type="number"
                            placeholder="Min"
                            class="w-full rounded-lg border-gray-200 text-xs"
                        />
                    </div>
                    <button
                        type="button"
                        @click="supprimerValeur(vIndex, valIndex)"
                        class="col-span-1 text-center text-xs text-gray-400 hover:text-red-500"
                    >
                        ✕
                    </button>
                </div>
            </div>

            <button type="button" @click="ajouterValeur(vIndex)" class="mt-2 text-xs font-medium text-[#881337] hover:underline">
                + Ajouter une valeur
            </button>
        </div>

        <button
            type="button"
            @click="ajouterVariante"
            class="rounded-xl border border-dashed border-[#881337]/40 px-4 py-2 text-xs font-semibold text-[#881337] hover:bg-[#881337]/5"
        >
            + Ajouter une variante
        </button>
    </div>
</template>