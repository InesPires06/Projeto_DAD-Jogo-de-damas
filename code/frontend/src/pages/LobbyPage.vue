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
const successMessage = ref("");

const showError = (msg) => {
  errorMessage.value = msg;
  setTimeout(() => {
    errorMessage.value = "";
  }, 3000);
};

// Ir buscar os jogos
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

// Quando um novo jogo é criado, atualizar o Lobby
const handleGameCreated = () => {
  fetchGames();
};

// Configurar Socket.IO
onMounted(() => {
  fetchGames();

  socket.on("game_created", handleGameCreated);
});

// Limpar ligação ao sair do Lobby
onUnmounted(() => {
  socket.off("game_created", handleGameCreated);
  socket.disconnect();
});

// Criar jogo
const createGame = async (gameType) => {
  if (gameType === "ranked" && !authStore.isLoggedIn) {
    showError("Tens de iniciar sessão para jogar competitivo.");
    return;
  }

  try {
    const response = await axios.post(`${import.meta.env.VITE_API_URL}/api/games`, {
      game_type: gameType,
      is_bot: false,
    });

    const newGameId = response.data.game.id;
    router.push(`/game/${newGameId}`);
  } catch (error) {
    showError(error.response?.data?.error || "Erro ao criar jogo.");
  }
};

// Entrar ou assistir a um jogo
const joinGame = async (game) => {
  const myId = authStore.user?.id;

  if (game.player1_user_id === myId) {
    router.push(`/game/${game.id}?role=player1`);
    return;
  }

  if (game.player2_user_id === myId) {
    router.push(`/game/${game.id}?role=player2`);
    return;
  }

  if (game.player2_user_id !== null) {
    router.push(`/game/${game.id}?role=spectator`);
    return;
  }

  try {
    await axios.post(`${import.meta.env.VITE_API_URL}/api/games/${game.id}/join`);
    router.push(`/game/${game.id}?role=player2`);
  } catch (error) {
    console.error("Erro ao entrar no jogo:", error);
    alert(error.response?.data?.error || "Erro ao entrar no jogo");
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

    <!-- Cabeçalho do Salão -->
    <div class="flex items-center space-x-2">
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

          <!-- Tipo e número do jogo -->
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

            <span class="text-xs text-slate-400">
              Jogo #{{ game.id }}
            </span>

          </div>

          <!-- Jogadores -->
          <div class="pt-2">

            <p class="text-sm font-semibold text-slate-700">
              Jogador 1:
              <span class="font-normal">
                {{ game.player1?.name || "Desconhecido" }}
              </span>
            </p>

            <p class="text-sm font-semibold text-slate-700">
              Jogador 2:

              <span
                class="font-normal"
                :class="!game.player2 ? 'text-amber-600 italic' : ''"
              >
                {{ game.player2?.name || "À espera de oponente..." }}
              </span>

            </p>

          </div>

        </div>

        <!-- Aposta e botão -->
        <div class="mt-4 pt-3 border-t flex items-center justify-between">

          <span class="text-xs text-slate-500">
            Aposta:
            <strong class="text-slate-800">
              {{ game.stake || 0 }} moedas
            </strong>
          </span>

          <button
            @click="joinGame(game)"
            class="px-4 py-2 text-xs font-bold rounded-lg text-white transition-colors shadow-sm"
            :class="[
              game.player1_user_id === authStore.user?.id ||
              game.player2_user_id === authStore.user?.id
                ? 'bg-amber-600 hover:bg-amber-500'
                : game.player2_user_id === null
                ? 'bg-emerald-600 hover:bg-emerald-500'
                : 'bg-slate-600 hover:bg-slate-500',
            ]"
          >

            <template
              v-if="
                game.player1_user_id === authStore.user?.id ||
                game.player2_user_id === authStore.user?.id
              "
            >
              Continuar Jogo
            </template>

            <template v-else-if="game.player2_user_id === null">
              Entrar no Jogo
            </template>

            <template v-else>
              Assistir
            </template>

          </button>
        </div>
      </div>
    </div>

    <!-- Se não houver jogos -->
    <div
      v-if="!isLoading && games.length === 0"
      class="text-center py-10 text-slate-500"
    >
      Nenhum jogo ativo no momento.
      Clica em "+ Criar Jogo" para começar!
    </div>
  </div>
</template>