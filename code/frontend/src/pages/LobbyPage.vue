<template>
  <div class="space-y-6">
    <!-- Erros -->
    <div
      v-if="errorMessage"
      class="bg-rose-100 border border-rose-400 text-rose-700 px-4 py-3 rounded-xl"
    >
      <strong>Ops!</strong> {{ errorMessage }}
    </div>

    <!-- Banner anónimo -->
    <div
      v-if="!authStore.isLoggedIn || authStore.isGuest"
      class="bg-blue-50 border border-blue-300 text-blue-800 px-4 py-3 rounded-xl text-sm"
    >
      <template v-if="authStore.isGuest">
        Estás em <strong>modo convidado</strong>. Podes jogar partidas casuais.
      </template>
      <template v-else>
        Estás a navegar como <strong>anónimo</strong>.
      </template>

      Para torneios e partidas competitivas,
      <RouterLink to="/login" class="underline font-semibold">
        inicia sessão
      </RouterLink>.
    </div>

    <!-- Botões -->
    <div class="flex flex-wrap items-center gap-2">
      <button
        @click="createGame('casual')"
        class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white rounded-lg"
      >
        + Jogo Casual
      </button>

      <button
        @click="createGame('ranked')"
        class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white rounded-lg"
      >
        + Jogo Competitivo
      </button>

      <button
        @click="createGame('bot')"
        class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg"
      >
        🤖 Treino contra Bot
      </button>

      <button
        v-if="isAdmin"
        @click="createTournament"
        class="px-4 py-2 bg-purple-600 hover:bg-purple-500 text-white rounded-lg"
      >
        🏆 Criar Torneio
      </button>
    </div>

    <!-- TORNEIOS -->
    <section class="space-y-4">
      <div class="flex justify-between items-center">
        <h2 class="text-xl font-bold text-slate-800">
          🏆 Torneios
        </h2>

        <button
          @click="fetchTournaments"
          class="text-sm text-purple-600 hover:underline"
        >
          Atualizar
        </button>
      </div>

      <div
        v-if="isLoadingTournaments"
        class="text-center py-6 text-slate-500"
      >
        A carregar torneios...
      </div>

      <div
        v-else-if="tournaments.length === 0"
        class="text-center py-8 bg-white rounded-xl border text-slate-500"
      >
        Não existem torneios disponíveis.
      </div>

      <div
        v-else
        class="grid gap-4 md:grid-cols-2 lg:grid-cols-3"
      >
        <div
          v-for="tournament in tournaments"
          :key="tournament.id"
          class="bg-white border rounded-xl p-5 shadow-sm space-y-3 flex flex-col justify-between"
        >
          <div class="space-y-3">
            <div class="flex justify-between items-center gap-2">
              <h3 class="font-bold text-lg truncate">
                {{ tournament.name }}
              </h3>

              <span
                class="text-xs px-2 py-1 rounded-full shrink-0 font-semibold"
                :class="tournamentStatusClass(tournament.status)"
              >
                {{ tournamentStatusLabel(tournament.status) }}
              </span>
            </div>

            <div class="text-sm text-slate-600 space-y-1">
              <p>
                👥 Jogadores:
                <strong>
                  {{ tournament.players_count ?? tournament.players?.length ?? 0 }}
                  / {{ tournament.max_players }}
                </strong>
              </p>

              <p>
                🪙 Inscrição:
                <strong>
                  {{ tournament.entry_fee === 0 ? 'Gratuito' : `${tournament.entry_fee} moedas` }}
                </strong>
              </p>

              <p>
                💰 Prémio atual:
                <strong>{{ tournament.prize_pool ?? 0 }} moedas</strong>
              </p>

              <p v-if="tournament.status === 'ended' && tournament.winner?.name" class="text-purple-700 font-semibold">
                🥇 Vencedor: {{ tournament.winner.name }}
              </p>

              <p>
                👤 Criado por:
                {{ tournament.creator?.name || 'Administração' }}
              </p>
            </div>
          </div>

          <div class="pt-2">
            <button
              @click="viewTournament(tournament.id)"
              class="w-full bg-slate-700 hover:bg-slate-600 text-white py-2 rounded-lg text-sm"
            >
              Ver torneio
            </button>
          </div>
        </div>
      </div>
    </section>

    <!-- JOGOS -->
    <section class="space-y-4">
      <h2 class="text-xl font-bold text-slate-800">
        🎮 Jogos disponíveis
      </h2>

      <div
        v-if="isLoading"
        class="text-center py-10 text-slate-500"
      >
        A carregar jogos do servidor...
      </div>

      <div
        v-else-if="games.length === 0"
        class="text-center py-10 text-slate-500"
      >
        Nenhum jogo ativo no momento.
      </div>

      <div
        v-else
        class="grid gap-4 md:grid-cols-2 lg:grid-cols-3"
      >
        <div
          v-for="game in games"
          :key="game.id"
          class="border rounded-xl p-5 bg-white shadow-sm flex flex-col justify-between"
        >
          <div class="space-y-2">
            <div class="flex justify-between items-center">
              <span
                class="text-xs font-semibold px-2.5 py-1 rounded-full"
                :class="gameTypeBadgeClass(game)"
              >
                {{ gameTypeLabel(game) }}
              </span>

              <span class="text-xs text-slate-400">
                Jogo #{{ game.id }}
              </span>
            </div>

            <p class="text-sm text-slate-700">
              Jogador 1:
              {{ game.player1?.name || 'Desconhecido' }}
            </p>

            <p class="text-sm text-slate-700">
              Jogador 2:
              {{
                game.player2?.name ||
                (game.is_bot ? '🤖 Bot' : 'À espera de oponente...')
              }}
            </p>
          </div>

          <div class="mt-4 pt-3 border-t flex items-center justify-between">
            <span class="text-xs text-slate-500">
              <template v-if="game.game_type === 'tournament'">
                Torneio <strong>#{{ game.tournament_id }}</strong>
              </template>
              <template v-else>
                Aposta: <strong>{{ game.stake || 0 }} moedas</strong>
              </template>
            </span>

            <button
              @click="joinGame(game)"
              :class="buttonClass(game)"
              class="px-4 py-2 text-xs font-bold rounded-lg text-white"
            >
              {{ buttonText(game) }}
            </button>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted, computed } from "vue";
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import axios from "axios";
import { io } from "socket.io-client";

const router = useRouter();
const authStore = useAuthStore();

const socket = io(import.meta.env.VITE_WS_URL);

const apiUrl = `${import.meta.env.VITE_API_URL}/api`;

const games = ref([]);
const tournaments = ref([]);

const isLoading = ref(true);
const isLoadingTournaments = ref(true);
const errorMessage = ref("");

const isAdmin = computed(() =>
  authStore.user?.type === "A" && !authStore.isGuest
);

const showError = (msg) => {
  errorMessage.value = msg;

  setTimeout(() => {
    errorMessage.value = "";
  }, 3000);
};

let latestFetchId = 0;

const fetchGames = async () => {
  const requestId = ++latestFetchId;
  try {
    const response = await axios.get(`${apiUrl}/games`);
    if (requestId === latestFetchId) {
      games.value = response.data;
    }
  } catch (error) {
    console.error("Erro ao carregar jogos:", error);
  } finally {
    if (requestId === latestFetchId) {
      isLoading.value = false;
    }
  }
};

const fetchTournaments = async () => {
  try {
    const response = await axios.get(`${apiUrl}/tournaments`);
    tournaments.value = response.data;
  } catch (error) {
    console.error("Erro ao carregar torneios:", error);
    showError("Não foi possível carregar os torneios.");
  } finally {
    isLoadingTournaments.value = false;
  }
};

const handleLobbyUpdated = (data) => {
  if (data?.event === "game_cancelled" || data?.event === "game_over") {
    games.value = games.value.filter(
      (g) => String(g.id) !== String(data.game_id)
    );
  }

  if (data?.event === "tournament_cancelled") {
    tournaments.value = tournaments.value.filter(
      (t) => String(t.id) !== String(data.tournament_id)
    );
    return;
  }

  if (data?.event?.startsWith("tournament_")) {
    fetchTournaments();
    if (data.event === "tournament_started" || data.event === "tournament_updated") {
      fetchGames();
    }
    return;
  }

  fetchGames();

  if (data?.event === "game_over") {
    fetchTournaments();
  }
};

const createTournament = () => {
  router.push("/tournaments/create");
};

const viewTournament = (id) => {
  router.push(`/tournaments/${id}`);
};

const tournamentStatusLabel = (status) => {
  const labels = {
    open: "Aberto",
    in_progress: "Em curso",
    ended: "Terminado",
    cancelled: "Cancelado",
  };
  return labels[status] || status;
};

const tournamentStatusClass = (status) => {
  const classes = {
    open: "bg-green-100 text-green-700",
    in_progress: "bg-purple-100 text-purple-700",
    ended: "bg-slate-200 text-slate-700",
    cancelled: "bg-rose-100 text-rose-700",
  };
  return classes[status] || "bg-slate-100 text-slate-600";
};

const gameTypeLabel = (game) => {
  if (game.game_type === "ranked") return "Competitivo";
  if (game.game_type === "tournament") {
    return game.round ? `Torneio · R${game.round}` : "Torneio";
  }
  return "Casual";
};

const gameTypeBadgeClass = (game) => {
  if (game.game_type === "ranked") return "bg-amber-100 text-amber-800";
  if (game.game_type === "tournament") return "bg-purple-100 text-purple-800";
  return "bg-blue-100 text-blue-800";
};

const isMyGame = (game) => {
  if (!authStore.isLoggedIn) return false;

  const myId = authStore.user?.id;

  return (
    game.player1_user_id === myId ||
    game.player2_user_id === myId
  );
};

const isRankedPending = (game) =>
  game.game_type === "ranked" && game.player2_user_id === null;

const isCasualPending = (game) =>
  game.game_type === "casual" && game.player2_user_id === null;

const buttonText = (game) => {
  if (isMyGame(game)) return "Continuar Jogo";

  if (game.player2_user_id !== null) return "Assistir";

  if (isRankedPending(game)) {
    return !authStore.isLoggedIn || authStore.isGuest
      ? "Login para jogar"
      : "Entrar no Jogo";
  }

  if (isCasualPending(game)) {
    return !authStore.isLoggedIn
      ? "Jogar como anónimo"
      : "Entrar no Jogo";
  }

  return "Entrar no Jogo";
};

const buttonClass = (game) => {
  if (isMyGame(game)) return "bg-amber-600 hover:bg-amber-500";

  if (game.player2_user_id !== null) return "bg-slate-600 hover:bg-slate-500";

  if (isRankedPending(game)) {
    return !authStore.isLoggedIn || authStore.isGuest
      ? "bg-blue-600 hover:bg-blue-500"
      : "bg-emerald-600 hover:bg-emerald-500";
  }

  return "bg-emerald-600 hover:bg-emerald-500";
};

const createGame = async (gameType) => {
  if (
    gameType === "ranked" &&
    (!authStore.isLoggedIn || authStore.isGuest)
  ) {
    router.push({ name: "login", query: { redirect: "/lobby" } });
    return;
  }

  if (!authStore.isLoggedIn) {
    try {
      await authStore.guestLogin();
    } catch {
      showError("Erro ao criar sessão de convidado.");
      return;
    }
  }

  const payload = gameType === "bot"
    ? { game_type: "casual", is_bot: true }
    : { game_type: gameType, is_bot: false };

  try {
    const response = await axios.post(`${apiUrl}/games`, payload);
    router.push(`/game/${response.data.game.id}`);
  } catch (error) {
    showError(error.response?.data?.error || "Erro ao criar jogo.");
  }
};

const joinGame = async (game) => {
  const myId = authStore.user?.id;

  if (
    authStore.isLoggedIn &&
    (game.player1_user_id === myId || game.player2_user_id === myId)
  ) {
    router.push(
      `/game/${game.id}?role=${game.player1_user_id === myId ? "player1" : "player2"}`
    );
    return;
  }

  if (game.player2_user_id !== null) {
    router.push(`/game/${game.id}?role=spectator`);
    return;
  }

  if (isRankedPending(game)) {
    if (!authStore.isLoggedIn || authStore.isGuest) {
      router.push({ name: "login", query: { redirect: "/lobby" } });
      return;
    }
  } else if (!authStore.isLoggedIn) {
    try {
      await authStore.guestLogin();
    } catch {
      showError("Erro ao criar sessão de convidado.");
      return;
    }
  }

  try {
    await axios.post(`${apiUrl}/games/${game.id}/join`);
    router.push(`/game/${game.id}?role=player2`);
  } catch (error) {
    showError(error.response?.data?.error || "Erro ao entrar no jogo.");
  }
};

onMounted(() => {
  socket.on("lobby_updated", handleLobbyUpdated);
  fetchGames();
  fetchTournaments();
});

onUnmounted(() => {
  socket.off("lobby_updated", handleLobbyUpdated);
  socket.disconnect();
});
</script>