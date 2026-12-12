<script setup>
import { ref, onMounted, onUnmounted } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import { io } from "socket.io-client";
import axios from "axios";
import GameBoard from "@/components/game/GameBoard.vue";

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const gameId = route.params.id;

// Conectar ao servidor Socket.IO
const socket = io("http://localhost:3000");

// Variáveis reativas do jogo
const playerWhite = ref({ name: "...", rating: 0, captured: 0, time: "05:00" });
const playerBlack = ref({ name: "...", rating: 0, captured: 0, time: "05:00" });
const currentTurn = ref("white");
const isSpectator = ref(true);
const currentPlayer = ref("Espectador");
const boardState = ref([]);
const myRole = ref("spectator");

// NOVO: Array para as jogadas possíveis (com caminhos para capturas múltiplas)
const validMoves = ref([]);

// Variáveis de Avisos e Vitória
const gameWinner = ref(null);
const errorMessage = ref("");
const showResignModal = ref(false);
const gameStatus = ref("Pending");

const showError = (msg) => {
  errorMessage.value = msg;
  setTimeout(() => {
    errorMessage.value = "";
  }, 3000);
};

// 1. Ir buscar os dados do jogo à API
const fetchGame = async () => {
  try {
    const response = await axios.get(`http://localhost:8000/api/games/${gameId}`);
    const game = response.data;
    gameStatus.value = game.status;

    if (game.player1) {
      playerWhite.value.name = game.player1.name;
    }

    if (game.player2) {
      playerBlack.value.name = game.player2.name;
    } else {
      playerBlack.value.name = "À espera de oponente...";
    }

    currentTurn.value = game.current_turn === 1 ? "white" : "black";
    boardState.value = game.board_state;

    const myId = authStore.user?.id;
    if (myId == game.player1_user_id) {
      isSpectator.value = false;
      myRole.value = "white";
      currentPlayer.value = game.player1.name;
    } else if (myId == game.player2_user_id) {
      isSpectator.value = false;
      myRole.value = "black";
      currentPlayer.value = game.player2.name;
    } else {
      isSpectator.value = true;
      myRole.value = "spectator";
      currentPlayer.value = "Espectador";
    }
  } catch (error) {
    console.error("Erro ao carregar o jogo:", error);
  }
};

// 2. Pedir ao Laravel as jogadas possíveis para a peça selecionada
const fetchValidMoves = async (row, col) => {
  try {
    const response = await axios.post(
      `http://localhost:8000/api/games/${gameId}/valid-moves`,
      {
        from_row: row,
        from_col: col,
      }
    );
    validMoves.value = response.data; // Vem com o array de 'path'
  } catch (error) {
    validMoves.value = [];
  }
};

// 3. Quando o tabuleiro avisa que uma peça foi selecionada
const onPieceSelected = (pos) => {
  if (isSpectator.value) return;
  if (pos.row === null) {
    validMoves.value = [];
  } else {
    fetchValidMoves(pos.row, pos.col);
  }
};

// 4. Quando o tabuleiro avisa que a jogada final foi feita
const handleMove = async (from, to) => {
  if (isSpectator.value) return;
  validMoves.value = [];

  try {
    const response = await axios.post(`http://localhost:8000/api/games/${gameId}/move`, {
      from_row: from.row,
      from_col: from.col,
      to_row: to.row,
      to_col: to.col,
    });

    boardState.value = response.data.board_state;
    currentTurn.value = response.data.current_turn === 1 ? "white" : "black";
  } catch (error) {
    showError(error.response?.data?.error || "Movimento inválido!");
  }
};

onMounted(() => {
  fetchGame();

  socket.emit("join_game", gameId);

  socket.on("move_made", (data) => {
    boardState.value = data.board_state;
    currentTurn.value = data.current_turn === 1 ? "white" : "black";
    validMoves.value = []; // Limpa bolinhas no adversário
  });

    socket.on("game_started", (data) => {
    playerBlack.value.name = data.player2_name;
    gameStatus.value = "Playing";
  });

  socket.on("game_over", (data) => {
    gameStatus.value = "Ended";
    let reasonText = "";
    if (data.end_reason === "blocked") {
      reasonText = " (O adversário ficou bloqueado!)";
    } else if (data.end_reason === "no_pieces") {
      reasonText = " (O adversário ficou sem peças!)";
    }

    if (data.winner_id === authStore.user?.id) {
      gameWinner.value = "🎉 Parabéns! Ganhaste o jogo!" + reasonText;
    } else {
      gameWinner.value = "😢 O teu adversário ganhou o jogo." + reasonText;
    }
  });
});

onUnmounted(() => {
  socket.disconnect();
});

// Desistir (com modal)
const confirmResign = async () => {
  try {
    if (gameStatus.value === "Pending") {
      await axios.delete(`http://localhost:8000/api/games/${gameId}`);
      showResignModal.value = false;
      router.push("/lobby");
      return;
    }
    await axios.post(`http://localhost:8000/api/games/${gameId}/resign`);
    showResignModal.value = false;
    gameStatus.value = "Ended";
    gameWinner.value = "Desististe. O adversário ganhou o jogo.";
  } catch (error) {
    showResignModal.value = false;
    showError(error.response?.data?.error || "Erro ao desistir.");
  }
};

// Oferecer empate
const offerDraw = () => {
  alert("Proposta de empate enviada ao oponente.");
};
</script>

<template>
  <div class="max-w-5xl mx-auto space-y-6">
    <!-- Aviso de Erro -->
    <div
      v-if="errorMessage"
      class="bg-rose-100 border border-rose-400 text-rose-700 px-4 py-3 rounded-xl shadow-sm transition-all"
    >
      <strong class="font-bold">Ops! </strong> {{ errorMessage }}
    </div>

    <!-- Banner de Vencedor -->
    <div
      v-if="gameWinner"
      class="bg-amber-500 text-white font-bold p-6 rounded-xl text-center text-xl shadow-lg flex flex-col items-center"
    >
      <p>{{ gameWinner }}</p>
      <RouterLink
        to="/lobby"
        class="mt-4 px-6 py-2 bg-white text-amber-700 rounded-lg hover:bg-amber-100 transition-colors"
      >
        Voltar ao Lobby
      </RouterLink>
    </div>

    <!-- Cabeçalho -->
    <div
      class="flex flex-wrap items-center justify-between gap-4 bg-white p-4 rounded-xl border shadow-sm"
    >
      <div class="flex items-center space-x-3">
        <span class="px-3 py-1 bg-amber-100 text-amber-900 font-bold rounded-lg text-sm">
          Partida #{{ gameId }}
        </span>
        <span
          class="text-xs font-semibold px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800"
        >
          {{ isSpectator ? "A assistir" : "Em Direto" }}
        </span>
      </div>

      <!-- Turno atual -->
      <div
        class="flex items-center space-x-2 px-4 py-1.5 rounded-full border bg-slate-50"
      >
        <span class="text-xs font-medium text-slate-500"> Turno Atual: </span>
        <span
          class="text-xs font-bold px-2 py-0.5 rounded uppercase tracking-wider"
          :class="
            currentTurn === 'white'
              ? 'bg-slate-200 text-slate-800'
              : 'bg-slate-900 text-white'
          "
        >
          {{ currentTurn === "white" ? "Peças Brancas" : "Peças Pretas" }}
        </span>
      </div>

      <RouterLink
        to="/lobby"
        class="text-xs font-medium text-slate-600 hover:text-slate-900"
      >
        ← Voltar ao Lobby
      </RouterLink>
    </div>

    <!-- Área principal -->
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6 items-start">
      <!-- LADO ESQUERDO: Mostra o adversário -->
      <div
        class="lg:col-span-1 bg-white p-4 rounded-xl border shadow-sm space-y-4 order-2 lg:order-1"
        v-if="myRole === 'white'"
      >
        <div class="flex items-center space-x-3">
          <div
            class="w-10 h-10 rounded-full bg-slate-900 text-white flex items-center justify-center font-bold text-sm"
          >
            P
          </div>
          <div>
            <h3 class="font-bold text-sm text-slate-800">{{ playerBlack.name }}</h3>
            <p class="text-xs text-slate-400">Rating: {{ playerBlack.rating }} pts</p>
          </div>
        </div>
        <div
          class="flex items-center justify-between text-xs pt-2 border-t text-slate-600"
        >
          <span>Tempo Restante:</span
          ><span class="font-mono font-bold bg-slate-100 px-2 py-1 rounded">{{
            playerBlack.time
          }}</span>
        </div>
      </div>

      <div
        class="lg:col-span-1 bg-white p-4 rounded-xl border shadow-sm space-y-4 order-2 lg:order-1"
        v-else
      >
        <div class="flex items-center space-x-3">
          <div
            class="w-10 h-10 rounded-full bg-slate-100 border-2 border-slate-300 text-slate-800 flex items-center justify-center font-bold text-sm"
          >
            B
          </div>
          <div>
            <h3 class="font-bold text-sm text-slate-800">{{ playerWhite.name }}</h3>
            <p class="text-xs text-slate-400">Rating: {{ playerWhite.rating }} pts</p>
          </div>
        </div>
        <div
          class="flex items-center justify-between text-xs pt-2 border-t text-slate-600"
        >
          <span>Tempo Restante:</span
          ><span class="font-mono font-bold bg-slate-100 px-2 py-1 rounded">{{
            playerWhite.time
          }}</span>
        </div>
      </div>

      <!-- CENTRO: Tabuleiro -->
      <div class="lg:col-span-2 flex justify-center order-1 lg:order-2">
        <GameBoard
          :board="boardState"
          :is-spectator="isSpectator"
          :current-turn="currentTurn"
          :my-role="myRole"
          :valid-moves="validMoves"
          :is-game-over="!!gameWinner"
          @move="handleMove"
          @piece-selected="onPieceSelected"
        />
      </div>

      <!-- LADO DIREITO: Mostra o teu cartão e os botões -->
      <div
        class="lg:col-span-1 bg-white p-4 rounded-xl border shadow-sm space-y-4 order-3"
        v-if="myRole === 'white'"
      >
        <div class="flex items-center space-x-3">
          <div
            class="w-10 h-10 rounded-full bg-slate-100 border-2 border-slate-300 text-slate-800 flex items-center justify-center font-bold text-sm"
          >
            B
          </div>
          <div>
            <h3 class="font-bold text-sm text-slate-800">{{ playerWhite.name }}</h3>
            <p class="text-xs text-slate-400">Rating: {{ playerWhite.rating }} pts</p>
          </div>
        </div>
        <div
          class="flex items-center justify-between text-xs pt-2 border-t text-slate-600"
        >
          <span>Tempo Restante:</span
          ><span class="font-mono font-bold bg-slate-100 px-2 py-1 rounded">{{
            playerWhite.time
          }}</span>
        </div>
        <div v-if="!isSpectator && gameStatus !== 'Ended'" class="pt-4 border-t space-y-2">
          <button
            v-if="gameStatus === 'Playing'" @click="offerDraw"
            class="w-full py-1.5 text-xs font-semibold rounded bg-slate-100 hover:bg-slate-200 text-slate-700"
          >
            Oferecer Empate
          </button>
          <button
            @click="showResignModal = true"
            class="w-full py-1.5 text-xs font-semibold rounded bg-rose-50 hover:bg-rose-100 text-rose-700"
          >
{{ gameStatus === "Pending" ? "Cancelar jogo" : "Desistir" }}
          </button>
        </div>
      </div>

      <div
        class="lg:col-span-1 bg-white p-4 rounded-xl border shadow-sm space-y-4 order-3"
        v-else
      >
        <div class="flex items-center space-x-3">
          <div
            class="w-10 h-10 rounded-full bg-slate-900 text-white flex items-center justify-center font-bold text-sm"
          >
            P
          </div>
          <div>
            <h3 class="font-bold text-sm text-slate-800">{{ playerBlack.name }}</h3>
            <p class="text-xs text-slate-400">Rating: {{ playerBlack.rating }} pts</p>
          </div>
        </div>
        <div
          class="flex items-center justify-between text-xs pt-2 border-t text-slate-600"
        >
          <span>Tempo Restante:</span
          ><span class="font-mono font-bold bg-slate-100 px-2 py-1 rounded">{{
            playerBlack.time
          }}</span>
        </div>
        <div v-if="!isSpectator && gameStatus !== 'Ended'" class="pt-4 border-t space-y-2">
          <button
            v-if="gameStatus === 'Playing'" @click="offerDraw"
            class="w-full py-1.5 text-xs font-semibold rounded bg-slate-100 hover:bg-slate-200 text-slate-700"
          >
            Oferecer Empate
          </button>
          <button
            @click="showResignModal = true"
            class="w-full py-1.5 text-xs font-semibold rounded bg-rose-50 hover:bg-rose-100 text-rose-700"
          >
{{ gameStatus === "Pending" ? "Cancelar jogo" : "Desistir" }}
          </button>
        </div>
      </div>
    </div>

    <!-- Informação do utilizador -->
    <p class="text-xs text-slate-500 text-center">
      {{
        isSpectator
          ? "Estás a assistir a esta partida."
          : "Estás a jogar como: " + currentPlayer
      }}
    </p>

    <!-- Modal de Desistência -->
    <div
      v-if="showResignModal"
      class="fixed inset-0 bg-black/60 flex items-center justify-center z-50"
    >
      <div
        class="bg-white rounded-2xl p-6 max-w-sm w-full shadow-2xl space-y-4 text-center"
      >
        <h3 class="text-lg font-bold text-slate-800">
  {{ gameStatus === "Pending" ? "Cancelar o jogo?" : "Desistir da partida?" }}
</h3>
<p v-if="gameStatus === 'Pending'" class="text-sm text-slate-500">
  O jogo é cancelado e a entrada (se for ranked) é devolvida.
</p>
<p v-else class="text-sm text-slate-500">
  Tens a certeza de que queres desistir? O teu adversário será declarado vencedor.
</p>
        <div class="flex space-x-3 pt-4">
          <button
            @click="showResignModal = false"
            class="flex-1 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl"
          >
            Cancelar
          </button>
          <button
            @click="confirmResign"
            class="flex-1 py-2 bg-rose-600 hover:bg-rose-500 text-white font-semibold rounded-xl"
          >
{{ gameStatus === "Pending" ? "Sim, cancelar" : "Sim, Desistir" }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
