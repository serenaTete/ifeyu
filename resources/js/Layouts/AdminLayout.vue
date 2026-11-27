<script setup>
import { ref, computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

defineProps({
  searchPlaceholder: {
    type: String,
    default: 'Rechercher une catégorie, prestation, praticienne...',
  },
});

const searchQuery = ref('');
defineEmits(['search']);

const page = usePage();
const currentUrl = computed(() => page.url);

const navItems = [
  { label: 'Tableau de bord', href: '/dashboard', exact: true },
  { label: 'Catégories & Prestations', href: '/dashboard/prestations', exact: false },
  { label: 'Staff (Praticiennes)', href: '/praticiennes', exact: false },
  { label: 'Réservations & Caisse', href: '/admin/reservations', exact: false },
];

const isActive = (item) => {
  if (item.exact) {
    return currentUrl.value === item.href;
  }
  return currentUrl.value.startsWith(item.href);
};
</script>

<template>
  <div class="min-h-screen bg-[#6B1426] p-3 md:p-6 flex items-center justify-center font-sans">
    <div class="w-full max-w-[1440px] min-h-[88vh] bg-[#FAF7F8] rounded-3xl shadow-2xl flex overflow-hidden">
      
      <!-- Sidebar Bordeaux -->
      <aside class="w-64 bg-[#7A182D] text-white flex flex-col justify-between py-8 px-4 shrink-0">
        <div>
          <!-- Logo -->
          <div class="flex flex-col items-center justify-center mb-10">
            <div class="w-14 h-14 rounded-full bg-white/10 flex items-center justify-center border border-white/20">
              <span class="text-xl font-bold tracking-wider">IB</span>
            </div>
            <span class="text-xs tracking-widest uppercase text-white/70 mt-2 font-semibold">Ifeyu Beauty</span>
          </div>

          <!-- Navigation dynamique -->
          <nav class="space-y-2">
            <Link
              v-for="item in navItems"
              :key="item.href"
              :href="item.href"
              :class="
                isActive(item)
                  ? 'bg-white text-[#7A182D] font-semibold shadow-sm'
                  : 'text-white/80 hover:bg-white/10'
              "
              class="flex items-center gap-3 px-4 py-3 rounded-xl transition text-sm"
            >
              <span>{{ item.label }}</span>
            </Link>
          </nav>
        </div>

        <!-- Carte inférieure + Lien Site Vitrine -->
        <div class="space-y-3">
          <Link
            href="/"
            target="_blank"
            class="block w-full py-2.5 px-3 bg-white/10 hover:bg-white/20 rounded-xl text-xs text-center text-white font-medium border border-white/15 transition"
          >
            Voir le site vitrine &rarr;
          </Link>

          <div class="bg-[#5E1122] rounded-2xl p-4 text-center border border-white/10">
            <p class="text-xs text-white/80 mb-3">Gestion complète des services, équipe et caisse</p>
            <span class="inline-block w-full py-2 bg-[#9E243E] rounded-lg text-xs font-medium">
              Espace Admin
            </span>
          </div>
        </div>
      </aside>

      <!-- Contenu Principal -->
      <div class="flex-1 flex flex-col bg-white overflow-y-auto">
        <!-- Topbar -->
        <header class="h-20 border-b border-gray-100 px-8 flex items-center justify-between shrink-0">
          <div class="relative w-80">
            <input
              v-model="searchQuery"
              @input="$emit('search', searchQuery)"
              type="text"
              :placeholder="searchPlaceholder"
              class="w-full bg-gray-100 text-sm rounded-full pl-10 pr-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-[#7A182D]/30"
            />
            <svg class="w-4 h-4 text-gray-400 absolute left-3.5 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
          </div>

          <!-- Profil Admin -->
          <div class="flex items-center gap-4">
            <div class="text-right">
              <p class="text-sm font-bold text-gray-800">Admin</p>
              <p class="text-xs text-gray-400">Operations Manager</p>
            </div>
            <div class="w-10 h-10 rounded-full bg-[#7A182D] text-white flex items-center justify-center font-bold">
              A
            </div>
          </div>
        </header>

        <!-- Slot Page -->
        <main class="p-8 flex-1 bg-[#FAF7F8]/50">
          <slot />
        </main>
      </div>
    </div>
  </div>
</template>