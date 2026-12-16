<script setup>
import { ref, onMounted, onUnmounted } from "vue";
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import axios from "axios";
import { io } from "socket.io-client";

const socket = io(import.meta.env.VITE_WS_URL);
const router = useRouter();
const authStore = useAuthStore();

const games = ref([]);
const isLoading = ref(true);
const errorMessage = ref("");

const showError = (msg) => {
  errorMessage.value = msg;
  setTimeout(() => {
    errorMessage.value = "";
  }, 3000);
};

const fetchGames = async () => {
  try {
    const response = await axios.get(`${import.meta.env.VITE_API_URL}/api/games`);
    games.value = response.data;
  } catch (error) {
    console.error("Erro ao carregar os jogos:", error);
  } finally {
    isLoading.value = false;
  }
};

const handleGameCreated = () => {
  fetchGames();
};

onMounted(() => {
  fetchGames();
  socket.on("game_created", handleGameCreated);
});

onUnmounted(() => {
  socket.off("game_created", handleGameCreated);
  socket.disconnect();
});

// ---- Helpers ----
const isMyGame = (game) => {
  if (!authStore.isLoggedIn) return false;
  const myId = authStore.user?.id;
  return game.player1_user_id === myId || game.player2_user_id === myId;
};

const isRankedPending = (game) =>
  game.game_type === "ranked" && game.player2_user_id === null;
const isCasualPending = (game) =>
  game.game_type === "casual" && game.player2_user_id === null;

const buttonText = (game) => {
  // Jogo que já é meu → continuar
  if (isMyGame(game)) return "Continuar Jogo";

  // Jogo em curso (2 jogadores) → assistir
  if (game.player2_user_id !== null) return "Assistir";

  // Pending ranked → só conta real
  if (isRankedPending(game)) {
    return !authStore.isLoggedIn || authStore.isGuest
      ? "Login para jogar"
      : "Entrar no Jogo";
  }

  // Pending casual → guest pode jogar
  if (isCasualPending(game)) {
    if (!authStore.isLoggedIn) return "Jogar como anónimo";
    return "Entrar no Jogo";
  }

  return "Entrar no Jogo";
};

const buttonClass = (game) => {
  if (isMyGame(game)) return "bg-amber-600 hover:bg-amber-500";

  if (game.player2_user_id !== null) return "bg-slate-600 hover:bg-slate-500";

  // Pending ranked → azul para "Login"
  if (isRankedPending(game)) {
    return !authStore.isLoggedIn || authStore.isGuest
      ? "bg-blue-600 hover:bg-blue-500"
      : "bg-emerald-600 hover:bg-emerald-500";
  }

  // Pending casual → sempre verde
  return "bg-emerald-600 hover:bg-emerald-500";
};

// ---- Criar jogo ----
const createGame = async (gameType) => {
  // Ranked → sempre requer conta real
  if (gameType === "ranked" && (!authStore.isLoggedIn || authStore.isGuest)) {
    router.push({ name: "login", query: { redirect: "/lobby" } });
    return;
  }

  // Casual ou Bot → se anónimo, cria guest automaticamente
  if (!authStore.isLoggedIn) {
    try {
      await authStore.guestLogin();
    } catch (e) {
      showError("Erro ao criar sessão de convidado.");
      return;
    }
  }

  // Bot → se for chamado, força is_bot=true
  const payload =
    gameType === "bot"
      ? { game_type: "casual", is_bot: true }
      : { game_type: gameType, is_bot: false };

  try {
    const response = await axios.post(
      `${import.meta.env.VITE_API_URL}/api/games`,
      payload
    );
    const newGameId = response.data.game.id;
    router.push(`/game/${newGameId}`);
  } catch (error) {
    showError(error.response?.data?.error || "Erro ao criar jogo.");
  }
};

// ---- Entrar / assistir ----
const joinGame = async (game) => {
  const myId = authStore.user?.id;

  // Se já é meu → continuar
  if (
    authStore.isLoggedIn &&
    (game.player1_user_id === myId || game.player2_user_id === myId)
  ) {
    router.push(
      `/game/${game.id}?role=${game.player1_user_id === myId ? "player1" : "player2"}`
    );
    return;
  }

  // Jogo tem 2 jogadores → assistir (sem login)
  if (game.player2_user_id !== null) {
    router.push(`/game/${game.id}?role=spectator`);
    return;
  }

  // Jogo pendente → quer entrar
  if (isRankedPending(game)) {
    // Ranked → só conta real
    if (!authStore.isLoggedIn || authStore.isGuest) {
      router.push({ name: "login", query: { redirect: "/lobby" } });
      return;
    }
  } else {
    // Casual → se anónimo, cria guest
    if (!authStore.isLoggedIn) {
      try {
        await authStore.guestLogin();
      } catch (e) {
        showError("Erro ao criar sessão de convidado.");
        return;
      }
    }
  }

  try {
    await axios.post(`${import.meta.env.VITE_API_URL}/api/games/${game.id}/join`);
    router.push(`/game/${game.id}?role=player2`);
  } catch (error) {
    showError(error.response?.data?.error || "Erro ao entrar no jogo");
  }
};
</script>

<template>
  <div class="space-y-6">
    <!-- Aviso de Erro -->
    <div
      v-if="errorMessage"
      class="bg-rose-100 border border-rose-400 text-rose-700 px-4 py-3 rounded-xl shadow-sm transition-all"
    >
      <strong class="font-bold">Ops! </strong> {{ errorMessage }}
    </div>

    <!-- Banner anónimo / guest -->
    <div
      v-if="!authStore.isLoggedIn || authStore.isGuest"
      class="bg-blue-50 border border-blue-300 text-blue-800 px-4 py-3 rounded-xl text-sm"
    >
      <template v-if="authStore.isGuest">
        Estás em <strong>modo convidado</strong>. Podes assistir ou jogar partidas
        casuais. Para partidas competitivas, torneios e carteira,
        <RouterLink to="/login" class="underline font-semibold">inicia sessão</RouterLink
        >.
      </template>
      <template v-else>
        Estás a navegar como <strong>anónimo</strong>. Podes assistir ou jogar partidas
        casuais (será criada uma sessão de convidado). Para partidas competitivas e
        carteira,
        <RouterLink to="/login" class="underline font-semibold">inicia sessão</RouterLink
        >.
      </template>
    </div>

    <!-- Cabeçalho: criar jogos -->
    <div class="flex flex-wrap items-center gap-2">
      <button
        @click="createGame('casual')"
        class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white font-medium rounded-lg shadow transition-colors"
      >
        + Jogo Casual
      </button>

      <button
        @click="createGame('ranked')"
        class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-lg shadow transition-colors"
      >
        + Jogo Competitivo
      </button>

      <button
        @click="createGame('bot')"
        class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-medium rounded-lg shadow transition-colors"
      >
        🤖 Treino contra Bot
      </button>
    </div>

    <!-- Loading -->
    <div v-if="isLoading" class="text-center py-10 text-slate-500">
      A carregar jogos do servidor...
    </div>

    <!-- Lista de jogos -->
    <div v-else class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
      <div
        v-for="game in games"
        :key="game.id"
        class="border rounded-xl p-5 bg-white shadow-sm hover:shadow-md transition-shadow flex flex-col justify-between"
      >
        <div class="space-y-2">
          <div class="flex justify-between items-center">
            <span
              class="text-xs font-semibold px-2.5 py-0.5 rounded-full"
              :class="
                game.game_type === 'ranked'
                  ? 'bg-amber-100 text-amber-800'
                  : 'bg-blue-100 text-blue-800'
              "
            >
              {{ game.game_type === "ranked" ? "Competitivo" : "Casual" }}
            </span>
            <span class="text-xs text-slate-400">Jogo #{{ game.id }}</span>
          </div>

          <div class="pt-2">
            <p class="text-sm font-semibold text-slate-700">
              Jogador 1:
              <span class="font-normal">
                {{ game.player1?.name || "Desconhecido" }}
              </span>
            </p>
            <p class="text-sm font-semibold text-slate-700">
              Jogador 2:
              <span v-if="game.player2?.name" class="font-normal">
                {{ game.player2.name }}
              </span>
              <span v-else-if="game.is_bot" class="font-normal"> 🤖 Bot </span>
              <span v-else class="font-normal text-amber-600 italic">
                À espera de oponente...
              </span>
            </p>
          </div>
        </div>

        <div class="mt-4 pt-3 border-t flex items-center justify-between">
          <span class="text-xs text-slate-500">
            Aposta:
            <strong class="text-slate-800">{{ game.stake || 0 }} moedas</strong>
          </span>

          <button
            @click="joinGame(game)"
            :class="buttonClass(game)"
            class="px-4 py-2 text-xs font-bold rounded-lg text-white transition-colors shadow-sm"
          >
            {{ buttonText(game) }}
          </button>
        </div>
      </div>
    </div>

    <!-- Sem jogos -->
    <div v-if="!isLoading && games.length === 0" class="text-center py-10 text-slate-500">
      Nenhum jogo ativo no momento.
      <template v-if="authStore.isLoggedIn && !authStore.isGuest">
        Clica em "+ Jogo Casual" para começar!
      </template>
      <template v-else>
        Clica em "+ Jogo Casual" (será criada uma sessão de convidado) ou
        <RouterLink to="/login" class="underline font-semibold">inicia sessão</RouterLink>
        para partidas competitivas.
      </template>
    </div>
  </div>
</template>
