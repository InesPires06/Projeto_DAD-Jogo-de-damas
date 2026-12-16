<script setup>
import { ref, computed, onMounted } from "vue";
import axios from "axios";
import { useAuthStore } from "@/stores/auth";

const authStore = useAuthStore();
const user = computed(() => authStore.user || {});

const stats = ref({ played: 0, wins: 0, losses: 0, draws: 0 });
const games = ref([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);

const winRate = computed(() =>
  stats.value.played ? Math.round((stats.value.wins / stats.value.played) * 100) : 0
);

const memberSince = computed(() =>
  user.value.created_at
    ? new Date(user.value.created_at).toLocaleDateString("pt-PT", {
        month: "long",
        year: "numeric",
      })
    : "-"
);

const resultLabel = { win: "Vitória", loss: "Derrota", draw: "Empate" };

const formatDuration = (seconds) => {
  const t = Math.round(Number(seconds) || 0);
  if (!t) return "-";
  const m = Math.floor(t / 60);
  return m ? `${m}m ${String(t % 60).padStart(2, "0")}s` : `${t}s`;
};

const fetchGames = async () => {
  loading.value = true;
  try {
    const res = await axios.get(`${import.meta.env.VITE_API_URL}/api/users/me/games`, {
      params: { page: page.value },
    });
    stats.value = res.data.stats;
    games.value = res.data.games.data;
    lastPage.value = res.data.games.last_page;
  } catch (e) {
    console.error("Erro ao carregar o histórico:", e);
  } finally {
    loading.value = false;
  }
};

const goToPage = (p) => {
  if (p < 1 || p > lastPage.value) return;
  page.value = p;
  fetchGames();
};

onMounted(() => {
  authStore.fetchUser();
  fetchGames();
});

const isEditing = ref(false);
const editForm = ref({ name: "", email: "" });

const toggleEdit = () => {
  if (!isEditing.value) {
    editForm.value = { name: user.value.name, email: user.value.email };
  }
  isEditing.value = !isEditing.value;
};

const saveProfile = () => {
  isEditing.value = false;
  alert("Perfil atualizado com sucesso!");
};
</script>

<template>
  <div class="max-w-4xl mx-auto space-y-8">
    <!-- Cabeçalho do Perfil -->
    <div
      class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-amber-200/80 pb-6"
    >
      <div>
        <div
          class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-amber-100/80 text-amber-900 text-xs font-semibold mb-2"
        >
          <span>♟️ Ficha de Membro</span>
        </div>
        <h1 class="text-3xl font-serif font-bold text-amber-950">Perfil do Jogador</h1>
      </div>

      <button
        v-if="!authStore.isGuest"
        @click="toggleEdit"
        class="self-start sm:self-auto px-4 py-2 bg-white border border-amber-300 hover:bg-amber-50 text-amber-950 font-semibold text-xs rounded-xl shadow-sm transition-all"
      >
        {{ isEditing ? "Cancelar Edição" : "✏️ Editar Perfil" }}
      </button>
    </div>

    <!-- CARTÃO DE PERFIL + ESTATÍSTICAS -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
      <!-- Detalhes do Utilizador -->
      <div
        class="bg-white p-6 rounded-2xl border border-amber-200/80 shadow-sm space-y-4 flex flex-col justify-between"
      >
        <div class="space-y-3 text-center sm:text-left">
          <div
            class="w-16 h-16 rounded-2xl bg-amber-800 text-amber-100 flex items-center justify-center font-serif text-2xl font-bold shadow-md mx-auto sm:mx-0"
          >
            {{ (user.name || "?").charAt(0) }}
          </div>
          <div>
            <h2 class="text-xl font-serif font-bold text-amber-950">{{ user.name }}</h2>
            <p class="text-xs text-stone-500">@{{ user.nickname }}</p>
          </div>
        </div>

        <div class="pt-4 border-t border-stone-100 space-y-2 text-xs text-stone-600">
          <!-- Email: escondido para guests (placeholder @guest.local) -->
          <div v-if="!authStore.isGuest" class="flex justify-between">
            <span>Email:</span>
            <strong class="text-stone-800">{{ user.email }}</strong>
          </div>
          <div v-else class="flex justify-between">
            <span>Email:</span>
            <strong class="text-amber-700 italic">Modo convidado</strong>
          </div>

          <div class="flex justify-between">
            <span>Membro desde:</span>
            <strong class="text-stone-800">{{ memberSince }}</strong>
          </div>
          <div class="flex justify-between">
            <span>Pontuação:</span>
            <strong class="text-amber-800 font-serif font-bold text-sm"
              >{{ user.rank_points }} pts</strong
            >
          </div>

          <!-- Saldo: escondido para guests (não podem usar carteira) -->
          <div v-if="!authStore.isGuest" class="flex justify-between">
            <span>Saldo:</span>
            <strong class="text-stone-800">{{ user.coins_balance }} moedas</strong>
          </div>
          <div v-else class="flex justify-between">
            <span>Saldo:</span>
            <strong class="text-amber-700 italic">Cria conta</strong>
          </div>
        </div>
      </div>

      <!-- Estatísticas -->
      <div
        class="md:col-span-2 bg-white p-6 rounded-2xl border border-amber-200/80 shadow-sm space-y-4"
      >
        <h3 class="text-base font-serif font-bold text-amber-950">
          Estatísticas de Jogo
        </h3>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
          <div
            class="bg-amber-50/50 p-4 rounded-xl border border-amber-200/60 text-center"
          >
            <span class="text-xs text-stone-500 uppercase font-semibold">Jogos</span>
            <p class="text-2xl font-serif font-bold text-amber-950 mt-1">
              {{ stats.played }}
            </p>
          </div>
          <div
            class="bg-emerald-50/50 p-4 rounded-xl border border-emerald-200/60 text-center"
          >
            <span class="text-xs text-emerald-700 uppercase font-semibold">Vitórias</span>
            <p class="text-2xl font-serif font-bold text-emerald-800 mt-1">
              {{ stats.wins }}
            </p>
          </div>
          <div class="bg-rose-50/50 p-4 rounded-xl border border-rose-200/60 text-center">
            <span class="text-xs text-rose-700 uppercase font-semibold">Derrotas</span>
            <p class="text-2xl font-serif font-bold text-rose-800 mt-1">
              {{ stats.losses }}
            </p>
          </div>
          <div class="bg-stone-50 p-4 rounded-xl border border-stone-200 text-center">
            <span class="text-xs text-stone-500 uppercase font-semibold">Empates</span>
            <p class="text-2xl font-serif font-bold text-stone-800 mt-1">
              {{ stats.draws }}
            </p>
          </div>
        </div>

        <div class="pt-2 space-y-1">
          <div class="flex justify-between text-xs text-stone-600 font-medium">
            <span>Taxa de Vitória</span>
            <span>{{ winRate }}%</span>
          </div>
          <div
            class="w-full h-2.5 bg-stone-100 rounded-full overflow-hidden border border-stone-200"
          >
            <div
              class="h-full bg-emerald-600 rounded-full"
              :style="{ width: `${winRate}%` }"
            ></div>
          </div>
        </div>
      </div>
    </div>

    <!-- FORMULÁRIO DE EDIÇÃO -->
    <div
      v-if="isEditing"
      class="bg-white p-6 rounded-2xl border border-amber-300 shadow-md space-y-4"
    >
      <h3 class="text-base font-serif font-bold text-amber-950">
        Alterar Dados Pessoais
      </h3>

      <form @submit.prevent="saveProfile" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="space-y-1">
          <label class="text-xs font-semibold text-stone-700">Nome Completo</label>
          <input
            v-model="editForm.name"
            type="text"
            class="w-full px-3 py-2 text-sm bg-stone-50 border border-stone-300 rounded-xl"
          />
        </div>
        <div class="space-y-1">
          <label class="text-xs font-semibold text-stone-700">Endereço de Email</label>
          <input
            v-if="!authStore.isGuest"
            v-model="editForm.email"
            type="email"
            class="w-full px-3 py-2 text-sm bg-stone-50 border border-stone-300 rounded-xl"
          />
          <!-- FIX: <input> é vazio em HTML — substituído por <div> -->
          <div
            v-else
            class="w-full px-3 py-2 text-xs text-amber-700 italic bg-amber-50 border border-amber-200 rounded-xl"
          >
            Modo convidado — sem email associado
          </div>
        </div>
        <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
          <button
            type="submit"
            class="px-5 py-2 bg-amber-800 hover:bg-amber-700 text-white font-bold text-xs rounded-xl shadow-sm"
          >
            Guardar Alterações
          </button>
        </div>
      </form>
    </div>

    <!-- HISTÓRICO DE PARTIDAS -->
    <div
      class="bg-white rounded-2xl border border-amber-200/80 shadow-sm overflow-hidden"
    >
      <div
        class="p-5 border-b border-amber-100 bg-amber-50/40 flex justify-between items-center"
      >
        <h2 class="text-base font-serif font-bold text-amber-950">
          Histórico de Partidas
        </h2>
        <span class="text-xs text-stone-500">Jogos terminados</span>
      </div>

      <div v-if="loading" class="p-6 text-center text-sm text-stone-400">
        A carregar...
      </div>
      <div v-else-if="games.length === 0" class="p-6 text-center text-sm text-stone-400">
        Ainda não tens jogos terminados.
      </div>

      <div v-else class="divide-y divide-stone-100">
        <div
          v-for="game in games"
          :key="game.id"
          class="p-4 flex items-center justify-between hover:bg-amber-50/20 transition-colors"
        >
          <div class="flex items-center space-x-4">
            <span
              class="px-2.5 py-1 rounded-md text-xs font-bold"
              :class="{
                'bg-emerald-100 text-emerald-800': game.result === 'win',
                'bg-rose-100 text-rose-800': game.result === 'loss',
                'bg-stone-100 text-stone-700': game.result === 'draw',
              }"
            >
              {{ resultLabel[game.result] }}
            </span>
            <div>
              <p class="text-sm font-semibold text-stone-800">vs. {{ game.opponent }}</p>
              <p class="text-xs text-stone-400">
                {{
                  game.game_type === "ranked"
                    ? "Competitivo"
                    : game.is_bot
                    ? "Treino"
                    : "Casual"
                }}
                <template v-if="game.stake > 0">
                  • Entrada: {{ game.stake }} moedas</template
                >
                • {{ formatDuration(game.total_time) }}
              </p>
            </div>
          </div>

          <div class="text-right">
            <span class="text-xs font-mono text-stone-400">
              {{
                game.ended_at ? new Date(game.ended_at).toLocaleDateString("pt-PT") : "-"
              }}
            </span>
          </div>
        </div>
      </div>

      <div
        v-if="lastPage > 1"
        class="p-4 border-t border-stone-100 flex items-center justify-center space-x-3"
      >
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
  </div>
</template>