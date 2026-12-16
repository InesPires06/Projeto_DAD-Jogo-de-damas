<script setup>
import { ref, onMounted } from "vue";
import axios from "axios";

const players = ref([]);
const page = ref(1);
const lastPage = ref(1);
const perPage = ref(20);
const loading = ref(false);

const fetchRanking = async () => {
  loading.value = true;
  try {
    const response = await axios.get(`${import.meta.env.VITE_API_URL}/api/ranking`, {
      params: { page: page.value },
    });
    players.value = response.data.data;
    lastPage.value = response.data.last_page;
    perPage.value = response.data.per_page;
  } catch (error) {
    console.error("Erro ao carregar o ranking:", error);
  } finally {
    loading.value = false;
  }
};

const goToPage = (p) => {
  if (p < 1 || p > lastPage.value) return;
  page.value = p;
  fetchRanking();
};

onMounted(fetchRanking);
</script>

<template>
  <div class="max-w-3xl mx-auto space-y-6">
    <h1 class="text-2xl font-bold text-slate-800">Ranking</h1>

    <div class="bg-white rounded-xl border shadow-sm overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
          <tr>
            <th class="px-4 py-3 text-left w-16">#</th>
            <th class="px-4 py-3 text-left">Jogador</th>
            <th class="px-4 py-3 text-right">Pontos</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loading">
            <td colspan="3" class="px-4 py-6 text-center text-slate-400">A carregar...</td>
          </tr>
          <tr v-else-if="players.length === 0">
            <td colspan="3" class="px-4 py-6 text-center text-slate-400">Sem jogadores.</td>
          </tr>
          <tr
            v-for="(player, index) in players"
            :key="player.id"
            class="border-t"
          >
            <td class="px-4 py-3 font-bold text-slate-700">
              {{ (page - 1) * perPage + index + 1 }}
            </td>
            <td class="px-4 py-3 text-slate-800">
              {{ player.nickname || player.name }}
            </td>
            <td class="px-4 py-3 text-right font-mono font-semibold text-amber-700">
              {{ player.rank_points }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="flex items-center justify-center space-x-3">
      <button
        @click="goToPage(page - 1)"
        :disabled="page <= 1"
        class="px-3 py-1.5 text-xs font-semibold rounded bg-slate-100 hover:bg-slate-200 text-slate-700 disabled:opacity-40"
      >
        Anterior
      </button>
      <span class="text-xs text-slate-500">Página {{ page }} de {{ lastPage }}</span>
      <button
        @click="goToPage(page + 1)"
        :disabled="page >= lastPage"
        class="px-3 py-1.5 text-xs font-semibold rounded bg-slate-100 hover:bg-slate-200 text-slate-700 disabled:opacity-40"
      >
        Seguinte
      </button>
    </div>
  </div>
</template>