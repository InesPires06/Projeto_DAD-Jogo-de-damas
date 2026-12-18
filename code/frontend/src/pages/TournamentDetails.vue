<template>
  <div class="max-w-3xl mx-auto p-6 space-y-6">
    <div>
      <button
        @click="router.push('/lobby')"
        class="text-sm text-purple-600 hover:underline font-medium"
      >
        ← Voltar ao lobby
      </button>
    </div>

    <div v-if="loading" class="text-center py-10 text-slate-500">
      A carregar torneio...
    </div>

    <div v-else-if="error" class="bg-red-100 text-red-700 p-4 rounded-xl">
      {{ error }}
    </div>

    <template v-else-if="tournament">
      <!-- Feedback inline -->
      <div
        v-if="feedback"
        class="px-4 py-3 rounded-xl text-sm font-medium"
        :class="feedbackType === 'error'
          ? 'bg-rose-100 text-rose-700 border border-rose-300'
          : 'bg-emerald-100 text-emerald-700 border border-emerald-300'"
      >
        {{ feedback }}
      </div>

      <!-- Header -->
      <div class="bg-white rounded-xl shadow p-6 space-y-3">
        <div class="flex flex-wrap justify-between items-start gap-3">
          <h1 class="text-2xl font-bold text-slate-800">
            🏆 {{ tournament.name }}
          </h1>

          <span
            class="px-3 py-1 rounded-full text-sm font-semibold"
            :class="statusClass(tournament.status)"
          >
            {{ statusLabel(tournament.status) }}
          </span>
        </div>

        <div class="flex flex-wrap gap-2">
          <span class="bg-purple-100 text-purple-700 px-3 py-1 rounded-full text-sm">
            {{ tournament.entry_fee === 0 ? "Gratuito" : `${tournament.entry_fee} moedas` }}
          </span>

          <span class="bg-blue-100 text-blue-700 px-3 py-1 rounded-full text-sm">
            {{ tournament.max_players }} jogadores
          </span>

          <span class="bg-amber-100 text-amber-800 px-3 py-1 rounded-full text-sm">
            Prémio: {{ tournament.prize_pool ?? 0 }} moedas
          </span>
        </div>

        <div
          v-if="tournament.status === 'ended' && tournament.winner"
          class="mt-3 bg-purple-50 border border-purple-200 rounded-lg p-4 text-purple-900 font-semibold"
        >
          🥇 Vencedor do torneio: {{ tournament.winner.name }}
          <span v-if="tournament.prize_pool > 0" class="font-normal">
            (prémio: {{ tournament.prize_pool }} moedas)
          </span>
        </div>
      </div>

      <!-- Informações -->
      <div class="bg-white rounded-xl shadow p-6 space-y-4">
        <h2 class="text-lg font-bold">📊 Informações do torneio</h2>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
          <div class="bg-gray-50 p-4 rounded-lg">
            <p class="text-xs text-gray-500">Inscrição</p>
            <p class="font-bold text-lg">{{ tournament.entry_fee }} moedas</p>
          </div>

          <div class="bg-gray-50 p-4 rounded-lg">
            <p class="text-xs text-gray-500">Prémio total</p>
            <p class="font-bold text-lg text-purple-700">{{ tournament.prize_pool ?? 0 }} moedas</p>
          </div>

          <div class="bg-gray-50 p-4 rounded-lg">
            <p class="text-xs text-gray-500">Jogadores</p>
            <p class="font-bold text-lg">
              {{ players.length }} / {{ tournament.max_players }}
            </p>
          </div>

          <div class="bg-gray-50 p-4 rounded-lg">
            <p class="text-xs text-gray-500">Vagas</p>
            <p class="font-bold text-lg">{{ availableSlots }}</p>
          </div>
        </div>

        <!-- Ocupação -->
        <div>
          <div class="flex justify-between text-sm mb-1">
            <span>Ocupação do torneio</span>
            <span>{{ occupancy }}%</span>
          </div>

          <div class="w-full bg-gray-200 rounded-full h-3">
            <div
              class="bg-purple-600 h-3 rounded-full transition-all"
              :style="{ width: occupancy + '%' }"
            ></div>
          </div>
        </div>
      </div>

      <!-- Ações / Inscrição -->
      <div class="bg-white rounded-xl shadow p-6 space-y-3">
        <h2 class="text-lg font-bold">🎮 Participação</h2>

        <button
          v-if="canJoin"
          @click="joinTournament"
          :disabled="submitting"
          class="w-full bg-purple-600 hover:bg-purple-700 text-white p-3 rounded-lg font-bold disabled:opacity-50"
        >
          {{ submitting ? "A inscrever..." : "Entrar no torneio" }}
        </button>

        <div v-else-if="isRegistered && tournament.status === 'open'" class="space-y-3">
          <p class="text-green-600 font-semibold">
            ✓ Já estás inscrito neste torneio!
          </p>

          <button
            @click="leaveTournament"
            :disabled="submitting"
            class="w-full bg-slate-200 hover:bg-slate-300 text-slate-800 p-2.5 rounded-lg font-semibold text-sm disabled:opacity-50"
          >
            {{ submitting ? "A processar..." : "Sair do torneio (reembolsar)" }}
          </button>
        </div>

        <p v-else-if="isRegistered" class="text-green-600 font-semibold">
          ✓ Estás inscrito neste torneio.
        </p>

        <p v-else-if="tournament.status === 'cancelled'" class="text-rose-600 font-medium">
          Este torneio foi cancelado. As inscrições pagas foram devolvidas.
        </p>

        <p v-else-if="tournament.status === 'ended'" class="text-slate-600">
          Este torneio já terminou.
        </p>

        <p v-else-if="tournament.status === 'in_progress'" class="text-slate-600">
          O torneio já está a decorrer. Podes assistir às partidas abaixo.
        </p>

        <p v-else-if="availableSlots <= 0" class="text-gray-500">
          Torneio cheio.
        </p>

        <p v-else class="text-gray-500">
          Inicia sessão com uma conta para participar.
        </p>

        <button
          v-if="isAdmin && tournament.status === 'open'"
          @click="cancelTournament"
          :disabled="submitting"
          class="w-full bg-rose-600 hover:bg-rose-700 text-white p-2.5 rounded-lg font-semibold text-sm disabled:opacity-50"
        >
          Cancelar torneio e reembolsar jogadores
        </button>
      </div>

      <!-- Jogadores -->
      <div class="bg-white rounded-xl shadow p-6 space-y-4">
        <h2 class="text-lg font-bold">👥 Jogadores inscritos</h2>

        <div v-if="players.length === 0" class="text-gray-500">
          Ainda não existem jogadores inscritos.
        </div>

        <div
          v-for="(player, index) in sortedPlayers"
          :key="player.id || index"
          class="flex items-center justify-between bg-gray-50 p-3 rounded-lg"
        >
          <div class="flex items-center gap-3">
            <div class="bg-purple-100 text-purple-700 rounded-full w-9 h-9 flex items-center justify-center font-bold">
              {{ player.pivot?.position || index + 1 }}
            </div>

            <div>
              <span class="font-medium">{{ player.name }}</span>
              <span v-if="player.rank_points !== undefined" class="text-xs text-slate-400 ml-2">
                {{ player.rank_points }} pts
              </span>
            </div>
          </div>

          <span
            v-if="player.pivot?.position === 1"
            class="text-purple-700 font-bold text-sm"
          >
            🥇 1.º Lugar
          </span>
          <span
            v-else-if="player.pivot?.position"
            class="text-slate-600 text-sm font-medium"
          >
            {{ player.pivot.position }}.º Lugar
          </span>
          <span v-else class="text-green-600 text-sm">
            {{ tournament.status === 'in_progress' ? 'Em prova' : 'Inscrito' }}
          </span>
        </div>
      </div>

      <!-- Rondas e Chave -->
      <div class="bg-white rounded-xl shadow p-6 space-y-4">
        <h2 class="text-lg font-bold">⚔️ Rondas e jogos</h2>

        <span class="text-xs text-slate-500">
            ⚖️ Em caso de empate, avança o jogador das peças pretas.
          </span>

        <div v-if="!tournament.rounds?.length" class="text-gray-500">
          As rondas são geradas automaticamente assim que o torneio encher.
        </div>

        <div
          v-for="round in tournament.rounds || []"
          :key="round.number"
          class="border rounded-lg p-4 space-y-3"
        >
          <h3 class="font-bold text-slate-800">
            {{ roundTitle(round.number) }}
          </h3>

          <div
            v-for="match in round.matches || []"
            :key="`${round.number}-${match.slot}`"
            class="bg-gray-50 rounded-lg p-3 flex flex-wrap justify-between items-center gap-3"
          >
            <div class="space-y-1">
              <div class="flex flex-wrap items-center gap-2 text-sm">
                <span :class="winnerTextClass(match, matchPlayer1(match)?.id)">
                  {{ matchPlayer1(match)?.name || "Por definir" }}
                </span>
                <span class="text-slate-400">vs</span>
                <span :class="winnerTextClass(match, matchPlayer2(match)?.id)">
                  {{ matchPlayer2(match)?.name || "Por definir" }}
                </span>
              </div>

              <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                <span v-if="match.game">Jogo #{{ match.game.id }}</span>
                <span
                  v-if="match.decided_by_tiebreak"
                  class="bg-amber-100 text-amber-800 px-2 py-0.5 rounded-full font-medium"
                >
                  Empate — passaram as pretas
                </span>
                <span v-if="match.status === 'ended' && match.game?.end_reason">
                  · {{ endReasonLabel(match.game.end_reason) }}
                </span>
              </div>
            </div>

            <div class="flex items-center gap-2">
              <button
                v-if="match.game && match.game.status === 'Playing'"
                @click="openGame(match.game)"
                :class="isUserInGame(match.game)
                  ? 'bg-purple-600 hover:bg-purple-700'
                  : 'bg-slate-600 hover:bg-slate-500'"
                class="px-3 py-1.5 rounded-lg text-white text-xs font-bold"
              >
                {{ isUserInGame(match.game) ? "Jogar" : "Assistir" }}
              </button>

              <span
                v-else-if="match.status === 'ended'"
                class="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-200 text-slate-700"
              >
                Terminado
              </span>

              <span
                v-else
                class="text-xs font-semibold px-2.5 py-1 rounded-full bg-purple-100 text-purple-700"
              >
                A decorrer
              </span>
            </div>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from "vue";
import { useRouter } from "vue-router";
import axios from "axios";
import { io } from "socket.io-client";
import { useAuthStore } from "@/stores/auth";

const props = defineProps({
  id: {
    type: [String, Number],
    required: true,
  },
});

const router = useRouter();
const authStore = useAuthStore();
const socket = io(import.meta.env.VITE_WS_URL);

const tournament = ref(null);
const players = ref([]);

const loading = ref(true);
const submitting = ref(false);
const error = ref("");
const feedback = ref("");
const feedbackType = ref("success");

const API_URL = `${import.meta.env.VITE_API_URL}/api`;

const showFeedback = (message, type = "success") => {
  feedback.value = message;
  feedbackType.value = type;
  setTimeout(() => {
    if (feedback.value === message) {
      feedback.value = "";
    }
  }, 4500);
};

const syncBalance = (newBalance) => {
  if (authStore.user && newBalance !== undefined && newBalance !== null) {
    authStore.user.coins_balance = newBalance;
  }
};

const isAdmin = computed(() =>
  authStore.user?.type === "A" && !authStore.isGuest
);

const availableSlots = computed(() => {
  if (!tournament.value) return 0;
  return Math.max(0, tournament.value.max_players - players.value.length);
});

const occupancy = computed(() => {
  if (!tournament.value?.max_players) return 0;
  return Math.min(100, Math.round((players.value.length / tournament.value.max_players) * 100));
});

const isRegistered = computed(() => {
  const userId = authStore.user?.id;
  return !!userId && players.value.some((p) => Number(p.id) === Number(userId));
});

const canJoin = computed(() => {
  return (
    authStore.isLoggedIn &&
    !authStore.isGuest &&
    tournament.value?.status === "open" &&
    availableSlots.value > 0 &&
    !isRegistered.value
  );
});

const sortedPlayers = computed(() => {
  return [...players.value].sort((a, b) => {
    const posA = a.pivot?.position ?? 999;
    const posB = b.pivot?.position ?? 999;
    return posA - posB;
  });
});

const statusLabel = (status) => {
  const labels = {
    open: "Aberto",
    in_progress: "Em curso",
    ended: "Terminado",
    cancelled: "Cancelado",
  };
  return labels[status] || status;
};

const statusClass = (status) => {
  const classes = {
    open: "bg-green-100 text-green-700",
    in_progress: "bg-purple-100 text-purple-700",
    ended: "bg-slate-200 text-slate-700",
    cancelled: "bg-rose-100 text-rose-700",
  };
  return classes[status] || "bg-slate-100 text-slate-700";
};

const roundTitle = (roundNumber) => {
  const total = tournament.value?.total_rounds;
  if (total && roundNumber === total) return "🏆 Final";
  if (total && roundNumber === total - 1) return "Meias-finais";
  return `Ronda ${roundNumber}`;
};

const endReasonLabel = (reason) => {
  const labels = {
    no_pieces: "Sem peças",
    blocked: "Bloqueado",
    resignation: "Desistência",
    timeout: "Tempo esgotado",
    agreement: "Empate acordado",
    draw_20_moves: "Empate (20 lances)",
    draw_forcada: "Empate (forçada)",
    draw_repetition: "Empate (repetição)",
  };
  return labels[reason] || reason;
};

const matchPlayer1 = (match) => match.game?.player1 || match.player1;
const matchPlayer2 = (match) => match.game?.player2 || match.player2;

const winnerTextClass = (match, playerId) => {
  if (!match.winner_id) return "font-medium text-slate-800";
  return Number(match.winner_id) === Number(playerId)
    ? "font-bold text-emerald-700"
    : "text-slate-400 line-through";
};

const isUserInGame = (game) => {
  const myId = Number(authStore.user?.id);
  return (
    authStore.isLoggedIn &&
    (Number(game.player1_user_id) === myId || Number(game.player2_user_id) === myId)
  );
};

const openGame = (game) => {
  const myId = Number(authStore.user?.id);
  let role = "spectator";
  if (authStore.isLoggedIn && Number(game.player1_user_id) === myId) role = "player1";
  else if (authStore.isLoggedIn && Number(game.player2_user_id) === myId) role = "player2";

  router.push(`/game/${game.id}?role=${role}`);
};

const applyTournamentData = (data) => {
  tournament.value = data;
  players.value = data?.players || [];
};

const fetchTournament = async ({ silent = false } = {}) => {
  if (!props.id || props.id === "undefined") {
    error.value = "ID do torneio inválido. Verifica a navegação.";
    loading.value = false;
    return;
  }

  if (!silent) {
    loading.value = true;
    error.value = "";
  }

  try {
    const response = await axios.get(
      `${API_URL}/tournaments/${encodeURIComponent(props.id)}`
    );
    applyTournamentData(response.data);
  } catch (err) {
    console.error("Erro ao carregar torneio:", err);
    if (!silent) {
      error.value =
        err.response?.data?.message || "Não foi possível carregar o torneio.";
    }
  } finally {
    if (!silent) {
      loading.value = false;
    }
  }
};

const joinTournament = async () => {
  if (!props.id || submitting.value) return;

  submitting.value = true;
  try {
    const response = await axios.post(
      `${API_URL}/tournaments/${encodeURIComponent(props.id)}/join`
    );
    syncBalance(response.data.new_balance);
    applyTournamentData(response.data.tournament);
    showFeedback(response.data.message || "Inscrição realizada com sucesso!");
  } catch (err) {
    showFeedback(
      err.response?.data?.message || "Não foi possível entrar no torneio.",
      "error"
    );
  } finally {
    submitting.value = false;
  }
};

const leaveTournament = async () => {
  if (!props.id || submitting.value) return;
  if (!window.confirm("Tens a certeza que queres sair deste torneio?")) return;

  submitting.value = true;
  try {
    const response = await axios.post(
      `${API_URL}/tournaments/${encodeURIComponent(props.id)}/leave`
    );
    syncBalance(response.data.new_balance);
    applyTournamentData(response.data.tournament);
    showFeedback(response.data.message || "Saíste do torneio.");
  } catch (err) {
    showFeedback(
      err.response?.data?.message || "Não foi possível sair do torneio.",
      "error"
    );
  } finally {
    submitting.value = false;
  }
};

const cancelTournament = async () => {
  if (!props.id || submitting.value) return;
  if (!window.confirm("Cancelar o torneio e reembolsar todos os jogadores inscritos?")) return;

  submitting.value = true;
  try {
    await axios.post(
      `${API_URL}/tournaments/${encodeURIComponent(props.id)}/cancel`
    );
    router.push("/lobby");
  } catch (err) {
    showFeedback(
      err.response?.data?.message || "Não foi possível cancelar o torneio.",
      "error"
    );
  } finally {
    submitting.value = false;
  }
};

const handleTournamentUpdated = (data) => {
  if (String(data?.tournament_id) !== String(props.id)) return;

  if (data?.event === "tournament_cancelled") {
    router.push("/lobby");
    return;
  }

  fetchTournament({ silent: true });
};

onMounted(() => {
  socket.on("tournament_updated", handleTournamentUpdated);
  fetchTournament();
});

onUnmounted(() => {
  socket.off("tournament_updated", handleTournamentUpdated);
  socket.disconnect();
});

watch(() => props.id, () => fetchTournament());
</script>