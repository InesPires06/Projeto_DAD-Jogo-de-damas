<script setup>
import { ref, onMounted, onUnmounted, computed } from "vue";
import axios from "axios";
import { useAuthStore } from "@/stores/auth";

const authStore = useAuthStore();

const activeTab = ref("stats");
const isLoading = ref(false);
const errorMessage = ref("");
const successMessage = ref("");

const stats = ref(null);
const users = ref([]);
const transactions = ref([]);
const auditLogs = ref([]);
const settings = ref({
  platform_fee_percent: "10",
  coins_per_euro: "10",
  ranked_entry_fee: "5",
  welcome_bonus: "50",
  game_time_limit: "600",
});

const userSearch = ref("");
const txFilter = ref("all");
const lastUpdated = ref(null);
const isRefreshingStats = ref(false);
const STATS_REFRESH_MS = 5000;
let statsInterval = null;
let isFetchingStats = false;
let isUnmounted = false;

const confirmModal = ref(null);
const isActing = ref(false);

const showError = (msg) => {
  errorMessage.value = msg;
  setTimeout(() => (errorMessage.value = ""), 4000);
};
const showSuccess = (msg) => {
  successMessage.value = msg;
  setTimeout(() => (successMessage.value = ""), 3000);
};

const fetchStats = async (silent = false) => {
  if (isFetchingStats) return;
  isFetchingStats = true;
  if (!silent) isRefreshingStats.value = true;
  try {
    const res = await axios.get(`${import.meta.env.VITE_API_URL}/api/admin/stats`);
    stats.value = res.data;
    lastUpdated.value = new Date();
  } catch (e) {
    if (!silent) {
      showError(e.response?.data?.error || "Erro ao carregar estatísticas.");
    }
  } finally {
    isFetchingStats = false;
    if (!silent) isRefreshingStats.value = false;
  }
};

const stopStatsPolling = () => {
  if (statsInterval) {
    clearInterval(statsInterval);
    statsInterval = null;
  }
};

const syncStatsPolling = () => {
  stopStatsPolling();
  if (!isUnmounted && activeTab.value === "stats" && !document.hidden) {
    statsInterval = setInterval(() => {
      fetchStats(true);
    }, STATS_REFRESH_MS);
  }
};

const handleVisibilityChange = () => {
  if (document.hidden) {
    stopStatsPolling();
  } else if (activeTab.value === "stats") {
    fetchStats(true);
    syncStatsPolling();
  }
};

const switchTab = async (tabId) => {
  activeTab.value = tabId;
  stopStatsPolling();
  if (tabId === "stats") await fetchStats();
  if (tabId === "users") await fetchUsers();
  if (tabId === "settings") await fetchSettings();
  if (tabId === "audit") {
    await fetchTransactions();
    await fetchAuditLogs();
  }
  syncStatsPolling();
};

const fetchUsers = async () => {
  try {
    const res = await axios.get(`${import.meta.env.VITE_API_URL}/api/admin/users`, {
      params: { search: userSearch.value || undefined },
    });
    users.value = res.data;
  } catch (e) {
    showError(e.response?.data?.error || "Erro ao carregar utilizadores.");
  }
};

const fetchTransactions = async () => {
  try {
    const res = await axios.get(`${import.meta.env.VITE_API_URL}/api/admin/transactions`);
    transactions.value = res.data;
  } catch (e) {
    showError(e.response?.data?.error || "Erro ao carregar transações.");
  }
};

const fetchAuditLogs = async () => {
  try {
    const res = await axios.get(`${import.meta.env.VITE_API_URL}/api/admin/audit-logs`);
    auditLogs.value = res.data;
  } catch (e) {
    showError(e.response?.data?.error || "Erro ao carregar audit logs.");
  }
};

const fetchSettings = async () => {
  try {
    const res = await axios.get(`${import.meta.env.VITE_API_URL}/api/admin/settings`);
    settings.value = { ...settings.value, ...res.data };
  } catch (e) {
    showError(e.response?.data?.error || "Erro ao carregar configurações.");
  }
};

const askBan = (user) => { confirmModal.value = { type: "ban", user }; };
const askUnban = (user) => { confirmModal.value = { type: "unban", user }; };

const cancelConfirm = () => {
  if (isActing.value) return;
  confirmModal.value = null;
};

const executeConfirm = async () => {
  if (!confirmModal.value) return;
  isActing.value = true;
  const { type, user } = confirmModal.value;

  try {
    if (type === "ban") {
      await axios.post(`${import.meta.env.VITE_API_URL}/api/admin/users/${user.id}/ban`, {
        reason: "Banido pelo admin",
      });
      showSuccess(`${user.name} foi banido.`);
    } else {
      await axios.post(`${import.meta.env.VITE_API_URL}/api/admin/users/${user.id}/unban`);
      showSuccess(`${user.name} foi desbanido.`);
    }
    await fetchUsers();
    await fetchStats();
    await fetchAuditLogs();
    confirmModal.value = null;
  } catch (e) {
    showError(e.response?.data?.error || "Erro ao executar ação.");
  } finally {
    isActing.value = false;
  }
};

const saveSettings = async () => {
  const fee = Number(settings.value.platform_fee_percent);
  if (Number.isNaN(fee) || fee < 0 || fee > 50) {
    showError("A taxa da plataforma tem de estar entre 0% e 50%.");
    return;
  }

  isLoading.value = true;
  try {
    await axios.put(`${import.meta.env.VITE_API_URL}/api/admin/settings`, {
      platform_fee_percent: fee,
      coins_per_euro: settings.value.coins_per_euro,
      ranked_entry_fee: settings.value.ranked_entry_fee,
      welcome_bonus: settings.value.welcome_bonus,
      game_time_limit: settings.value.game_time_limit,
    });
    showSuccess("Configurações atualizadas.");
    await fetchStats();
    await fetchAuditLogs();
    await fetchStats();
  } catch (e) {
    const errors = e.response?.data?.errors;
    const firstValidationError = errors ? Object.values(errors)[0]?.[0] : null;
    showError(
      firstValidationError ||
        e.response?.data?.message ||
        e.response?.data?.error ||
        "Erro ao guardar."
    );
  } finally {
    isLoading.value = false;
  }
};

const searchUsers = () => fetchUsers();

const filteredTransactions = computed(() => {
  if (txFilter.value === "all") return transactions.value;
  if (txFilter.value === "deposit") return transactions.value.filter((t) => t.coins > 0);
  return transactions.value.filter((t) => t.coins < 0);
});

const formatDate = (d) => new Date(d).toLocaleString("pt-PT");

const isGuestEmail = (email) =>
  typeof email === "string" && email.toLowerCase().endsWith("@guest.local");

const isGuestUser = (user) =>
  Boolean(user?.is_guest) || isGuestEmail(user?.email);

onMounted(async () => {
  document.addEventListener("visibilitychange", handleVisibilityChange);
  await fetchStats();
  syncStatsPolling();
  await fetchUsers();
  await fetchSettings();
  await fetchTransactions();
  await fetchAuditLogs();
});

onUnmounted(() => {
  isUnmounted = true;
  stopStatsPolling();
  document.removeEventListener("visibilitychange", handleVisibilityChange);
});
</script>

<template>
  <div class="max-w-6xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-3xl font-bold text-amber-950">Administração</h1>
        <p class="text-sm text-slate-500">
          Gestão da plataforma — sessão de {{ authStore.displayName }}
        </p>
      </div>
      <span class="px-3 py-1 bg-red-100 text-red-800 text-xs font-bold rounded-lg">ADMIN</span>
    </div>

    <div v-if="errorMessage" class="bg-rose-100 border border-rose-400 text-rose-700 px-4 py-3 rounded-xl">
      <strong>Erro: </strong>{{ errorMessage }}
    </div>
    <div v-if="successMessage" class="bg-emerald-100 border border-emerald-400 text-emerald-700 px-4 py-3 rounded-xl">
      <strong>Sucesso: </strong>{{ successMessage }}
    </div>

    <div class="flex gap-1 border-b overflow-x-auto">
      <button
        v-for="tab in [
          { id: 'stats', label: 'Estatísticas' },
          { id: 'users', label: 'Utilizadores' },
          { id: 'settings', label: 'Configurações' },
          { id: 'audit', label: 'Auditoria' },
        ]"
        :key="tab.id"
        @click="switchTab(tab.id)"
        :class="activeTab === tab.id ? 'border-amber-600 text-amber-900 font-bold' : 'text-slate-500 hover:text-slate-700'"
        class="px-4 py-2 border-b-2 transition-colors whitespace-nowrap"
      >
        {{ tab.label }}
      </button>
    </div>

    <!-- ESTATÍSTICAS -->
    <div v-if="activeTab === 'stats' && stats" class="space-y-4">
      <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-xl border shadow-sm">
          <p class="text-xs text-slate-500 uppercase">Utilizadores</p>
          <p class="text-3xl font-bold text-amber-950">{{ stats.users.total }}</p>
          <p class="text-xs text-slate-400 mt-1">
            {{ stats.users.players }} jogadores · {{ stats.users.admins }} admins
          </p>
          <p v-if="stats.users.guests > 0" class="text-xs text-slate-400 mt-0.5">
            {{ stats.users.guests }} convidados
          </p>
          <p v-if="stats.users.blocked > 0" class="text-xs text-rose-600 mt-1 font-semibold">
            {{ stats.users.blocked }} banidos
          </p>
        </div>

        <div class="bg-white p-5 rounded-xl border shadow-sm">
          <p class="text-xs text-slate-500 uppercase">Jogos</p>
          <p class="text-3xl font-bold text-amber-950">{{ stats.games.total }}</p>
          <p class="text-xs text-slate-400 mt-1">
            {{ stats.games.active }} ativos · {{ stats.games.finished }} terminados
          </p>
          <p v-if="stats.games.active > 0" class="text-xs text-slate-400 mt-0.5">
            {{ stats.games.pending }} pendentes · {{ stats.games.playing }} em curso
          </p>
          <p v-if="stats.games.interrupted > 0" class="text-xs text-amber-700 mt-0.5 font-semibold">
            {{ stats.games.interrupted }} interrompidos
          </p>
        </div>

        <div class="bg-white p-5 rounded-xl border shadow-sm">
          <p class="text-xs text-slate-500 uppercase">Moedas em circulação</p>
          <p class="text-3xl font-bold text-amber-950">{{ stats.coins.in_circulation }}</p>
          <p class="text-xs text-slate-400 mt-1">Total na carteira dos users</p>
        </div>

        <div class="bg-white p-5 rounded-xl border shadow-sm">
          <p class="text-xs text-slate-500 uppercase">Receita da plataforma</p>
          <p class="text-3xl font-bold text-emerald-700">{{ stats.coins.platform_fee }}</p>
          <p class="text-xs text-slate-400 mt-1">Taxas de {{ settings.platform_fee_percent }}% acumuladas</p>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white p-5 rounded-xl border shadow-sm">
          <p class="text-xs text-slate-500 uppercase">Transações totais</p>
          <p class="text-2xl font-bold text-amber-950">{{ stats.transactions.total }}</p>
          <p class="text-xs text-slate-400 mt-1">
            {{ stats.transactions.deposits_count }} depósitos · {{ stats.transactions.withdraws_count }} levantamentos · {{ stats.transactions.games_count }} de jogo
            <template v-if="stats.transactions.other_count > 0"> · {{ stats.transactions.other_count }} outras</template>
          </p>
        </div>

        <div class="bg-white p-5 rounded-xl border shadow-sm">
          <p class="text-xs text-slate-500 uppercase">Depósitos (€)</p>
          <p class="text-2xl font-bold text-emerald-700">{{ stats.transactions.deposits_euros }}€</p>
        </div>

        <div class="bg-white p-5 rounded-xl border shadow-sm">
          <p class="text-xs text-slate-500 uppercase">Levantamentos (€)</p>
          <p class="text-2xl font-bold text-rose-600">{{ stats.transactions.withdraws_euros }}€</p>
        </div>
      </div>

      <div class="flex items-center gap-4 flex-wrap">
        <button
          @click="fetchStats(false)"
          :disabled="isRefreshingStats"
          class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white text-sm font-semibold rounded-lg disabled:opacity-50"
        >
          {{ isRefreshingStats ? "A atualizar..." : "Atualizar" }}
        </button>

        <span class="text-xs text-emerald-700 font-medium">
          ● Atualização automática ({{ STATS_REFRESH_MS / 1000 }}s)
        </span>

        <span v-if="lastUpdated" class="text-xs text-slate-400">
          Atualizado: {{ formatDate(lastUpdated) }}
        </span>
      </div>
    </div>

    <!-- UTILIZADORES -->
    <div v-if="activeTab === 'users'" class="space-y-4">
      <div class="flex gap-2">
        <input
          v-model="userSearch"
          @keyup.enter="searchUsers"
          type="text"
          placeholder="Pesquisar por nome, email ou nickname..."
          class="flex-1 px-4 py-2 bg-white border rounded-lg text-sm"
        />
        <button @click="searchUsers" class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white text-sm font-semibold rounded-lg">
          Pesquisar
        </button>
      </div>

      <div class="bg-white rounded-xl border shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-xs text-slate-500 uppercase">
            <tr>
              <th class="text-left py-3 px-4">ID</th>
              <th class="text-left px-4">Nome</th>
              <th class="text-left px-4">Email</th>
              <th class="text-left px-4">Tipo</th>
              <th class="text-right px-4">Moedas</th>
              <th class="text-right px-4">Rank</th>
              <th class="text-center px-4">Estado</th>
              <th class="text-right px-4">Ações</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="u in users" :key="u.id" class="border-t hover:bg-slate-50">
              <td class="py-2 px-4 font-mono text-xs">{{ u.id }}</td>
              <td class="px-4 font-medium">{{ u.name }}</td>
              <td class="px-4 text-xs text-slate-600">
                <span v-if="isGuestUser(u)" class="italic text-slate-400">Sem email</span>
                <span v-else>{{ u.email || "—" }}</span>
              </td>
              <td class="px-4">
                <span
                  :class="
                    u.type === 'A'
                      ? 'bg-red-100 text-red-800'
                      : isGuestUser(u)
                        ? 'bg-amber-100 text-amber-800'
                        : 'bg-blue-100 text-blue-800'
                  "
                  class="text-xs font-bold px-2 py-0.5 rounded"
                >
                  {{ u.type === "A" ? "Admin" : isGuestUser(u) ? "Convidado" : "Player" }}
                </span>
              </td>
              <td class="px-4 text-right font-mono">
                <span v-if="isGuestUser(u)" class="text-slate-400">—</span>
                <span v-else>{{ u.coins_balance }}</span>
              </td>
              <td class="px-4 text-right font-mono text-xs">
                <span v-if="isGuestUser(u)" class="text-slate-400">—</span>
                <span v-else>{{ u.rank_points }}</span>
              </td>
              <td class="px-4 text-center">
                <span :class="u.blocked ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'" class="text-xs font-bold px-2 py-0.5 rounded">
                  {{ u.blocked ? "Banido" : "Ativo" }}
                </span>
              </td>
              <td class="px-4 text-right">
                <button v-if="!u.blocked && u.type !== 'A'" @click="askBan(u)" class="text-xs px-2 py-1 bg-rose-600 hover:bg-rose-500 text-white rounded">
                  Banir
                </button>
                <button v-else-if="u.blocked" @click="askUnban(u)" class="text-xs px-2 py-1 bg-emerald-600 hover:bg-emerald-500 text-white rounded">
                  Desbanir
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- CONFIGURAÇÕES -->
    <div v-if="activeTab === 'settings'" class="bg-white p-6 rounded-xl border shadow-sm space-y-4 max-w-xl">
      <h2 class="font-bold text-slate-800">Configurações do sistema</h2>

      <div class="space-y-3">
        <div>
          <label class="text-xs font-semibold text-slate-700">Taxa da plataforma (%)</label>
          <input v-model="settings.platform_fee_percent" type="number" min="0" max="50" class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm" />
          <p class="text-xs text-slate-400 mt-1">Percentagem retida em cada depósito e levantamento</p>
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-700">Moedas por Euro</label>
          <input v-model="settings.coins_per_euro" type="number" min="1" class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm" />
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-700">Taxa de entrada (Ranked)</label>
          <input v-model="settings.ranked_entry_fee" type="number" min="0" class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm" />
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-700">Bónus de boas-vindas (moedas)</label>
          <input v-model="settings.welcome_bonus" type="number" min="0" class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm" />
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-700">Tempo por jogador (segundos)</label>
          <input v-model="settings.game_time_limit" type="number" min="10" max="3600" class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm" />
        </div>
      </div>

      <button @click="saveSettings" :disabled="isLoading" class="w-full py-2.5 bg-amber-600 hover:bg-amber-500 text-white font-bold rounded-xl disabled:opacity-50">
        {{ isLoading ? "A guardar..." : "Guardar configurações" }}
      </button>
    </div>

    <!-- AUDITORIA -->
    <div v-if="activeTab === 'audit'" class="space-y-6">
      <div class="bg-white rounded-xl border shadow-sm">
        <div class="p-4 border-b flex items-center justify-between flex-wrap gap-2">
          <div>
            <h2 class="font-bold text-slate-800">Auditoria financeira — todas as transações</h2>
            <p class="text-xs text-slate-500">Todas as movimentações de moedas dos utilizadores</p>
          </div>
          <div class="flex gap-1">
            <button
              v-for="f in [{ id: 'all', label: 'Todas' }, { id: 'deposit', label: 'Depósitos' }, { id: 'withdraw', label: 'Levantamentos' }]"
              :key="f.id"
              @click="txFilter = f.id"
              :class="txFilter === f.id ? 'bg-amber-600 text-white' : 'bg-slate-100 text-slate-600'"
              class="px-3 py-1 text-xs font-semibold rounded"
            >
              {{ f.label }}
            </button>
          </div>
        </div>

        <div class="overflow-x-auto max-h-96">
          <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 uppercase sticky top-0">
              <tr>
                <th class="text-left py-2 px-4">Data</th>
                <th class="text-left px-4">User</th>
                <th class="text-left px-4">Tipo</th>
                <th class="text-right px-4">Moedas</th>
                <th class="text-right px-4">Euros</th>
                <th class="text-left px-4">Método</th>
                <th class="text-left px-4">Referência</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="t in filteredTransactions" :key="t.id" class="border-t hover:bg-slate-50">
                <td class="py-2 px-4 text-xs whitespace-nowrap">{{ formatDate(t.datetime) }}</td>
                <td class="px-4">
                  <div class="text-xs font-medium">{{ t.user }}</div>
                  <div v-if="t.email && !isGuestEmail(t.email)" class="text-xs text-slate-400">{{ t.email }}</div>
                  <div v-else-if="isGuestEmail(t.email)" class="text-xs italic text-slate-400">Sem email</div>
                </td>
                <td class="px-4 text-xs">
                  <span :class="t.coins > 0 ? 'text-emerald-700' : 'text-rose-700'" class="font-semibold">
                    {{ t.type_name === "Coin purchase" ? "Depósito" : t.type_name === "Withdraw" ? "Levantamento" : t.type_name }}
                  </span>
                </td>
                <td class="px-4 text-right font-mono font-bold" :class="t.coins > 0 ? 'text-emerald-600' : 'text-rose-600'">
                  {{ t.coins > 0 ? "+" : "" }}{{ t.coins }}
                </td>
                <td class="px-4 text-right font-mono text-xs">{{ t.euros != null ? t.euros + "€" : "-" }}</td>
                <td class="px-4 text-xs">{{ t.method ?? "-" }}</td>
                <td class="px-4 font-mono text-xs">{{ t.reference ?? "-" }}</td>
              </tr>
              <tr v-if="filteredTransactions.length === 0">
                <td colspan="7" class="py-6 text-center text-slate-400 text-sm">Sem transações.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bg-white rounded-xl border shadow-sm">
        <div class="p-4 border-b">
          <h2 class="font-bold text-slate-800">Log de ações administrativas</h2>
          <p class="text-xs text-slate-500">Registo de quem fez o quê (audit ledger)</p>
        </div>

        <div class="overflow-x-auto max-h-80">
          <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 uppercase sticky top-0">
              <tr>
                <th class="text-left py-2 px-4">Data</th>
                <th class="text-left px-4">Admin</th>
                <th class="text-left px-4">Ação</th>
                <th class="text-left px-4">Alvo</th>
                <th class="text-left px-4">Detalhes</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="log in auditLogs" :key="log.id" class="border-t hover:bg-slate-50">
                <td class="py-2 px-4 text-xs whitespace-nowrap">{{ formatDate(log.created_at) }}</td>
                <td class="px-4 text-xs font-medium">{{ log.admin?.name ?? "N/A" }}</td>
                <td class="px-4">
                  <span class="text-xs font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">{{ log.action }}</span>
                </td>
                <td class="px-4 text-xs">{{ log.target_type }}#{{ log.target_id }}</td>
                <td class="px-4 font-mono text-xs text-slate-500 max-w-xs truncate">
                  {{ log.details ? JSON.stringify(log.details) : "-" }}
                </td>
              </tr>
              <tr v-if="auditLogs.length === 0">
                <td colspan="5" class="py-6 text-center text-slate-400 text-sm">Nenhuma ação registada ainda.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- MODAL CONFIRMAÇÃO -->
    <Teleport to="body">
      <div
        v-if="confirmModal"
        class="fixed inset-0 bg-black/60 flex items-center justify-center z-[100] p-4"
        @click.self="cancelConfirm"
      >
        <div class="bg-white rounded-2xl p-6 max-w-sm w-full shadow-2xl space-y-4 text-center">
          <div
            :class="confirmModal.type === 'ban' ? 'bg-rose-100 text-rose-600' : 'bg-emerald-100 text-emerald-600'"
            class="w-12 h-12 rounded-full flex items-center justify-center text-2xl mx-auto"
          >
            {{ confirmModal.type === "ban" ? "🚫" : "✅" }}
          </div>

          <h3 class="text-lg font-bold text-slate-800">
            {{ confirmModal.type === "ban" ? "Banir utilizador?" : "Desbanir utilizador?" }}
          </h3>

          <p class="text-sm text-slate-500">
            <template v-if="confirmModal.type === 'ban'">
              Tens a certeza de que queres banir
              <strong class="text-slate-700">{{ confirmModal.user.name }}</strong>? O utilizador não conseguirá fazer login.
            </template>
            <template v-else>
              Queres desbanir
              <strong class="text-slate-700">{{ confirmModal.user.name }}</strong>? O utilizador voltará a poder fazer login.
            </template>
          </p>

          <div class="flex space-x-3 pt-2">
            <button @click="cancelConfirm" :disabled="isActing" class="flex-1 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl disabled:opacity-50">
              Cancelar
            </button>
            <button
              @click="executeConfirm"
              :disabled="isActing"
              :class="confirmModal.type === 'ban' ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500'"
              class="flex-1 py-2 text-white font-semibold rounded-xl disabled:opacity-50"
            >
              {{ isActing ? "A processar..." : confirmModal.type === "ban" ? "Sim, Banir" : "Sim, Desbanir" }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>