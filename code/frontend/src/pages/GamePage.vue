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

// Identificar o utilizador atual
const currentPlayer = ref("Espectador");

const boardState = ref([]);

const myRole = ref('spectator');

// 1. Ir buscar os dados do jogo à API assim que a página abre
const fetchGame = async () => {
  try {
    const response = await axios.get(`http://localhost:8000/api/games/${gameId}`);
    const game = response.data;

    // Preencher os dados do Jogador 1 (Brancas)
    if (game.player1) {
      playerWhite.value.name = game.player1.name;
    }

    // Preencher os dados do Jogador 2 (Pretas)
    if (game.player2) {
      playerBlack.value.name = game.player2.name;
    } else {
      playerBlack.value.name = "À espera de oponente...";
    }

    // Definir de quem é o turno
    currentTurn.value = game.current_turn === 1 ? "white" : "black";

    boardState.value = game.board_state;

    // Verificar se o utilizador atual é jogador ou espetador
    const myId = authStore.user?.id;
    if (myId == game.player1_user_id) {
      isSpectator.value = false;
      myRole.value = 'white'; 
      currentPlayer.value = game.player1.name;
    } else if (myId == game.player2_user_id) {
      isSpectator.value = false;
      myRole.value = 'black'; 
      currentPlayer.value = game.player2.name;
    } else {
      isSpectator.value = true;
      myRole.value = 'spectator'; 
      currentPlayer.value = "Espectador";
    }
  } catch (error) {
    console.error("Erro ao carregar o jogo:", error);
  }
};

const handleMove = async (from, to) => {
  if (isSpectator.value) return; // Espetadores não jogam

  try {
    const response = await axios.post(`http://localhost:8000/api/games/${gameId}/move`, {
      from_row: from.row,
      from_col: from.col,
      to_row: to.row,
      to_col: to.col,
    });

    // Se o movimento for válido, atualiza o ecrã
    boardState.value = response.data.board_state;
    currentTurn.value = response.data.current_turn === 1 ? "white" : "black";
  } catch (error) {
    alert(error.response?.data?.error || "Movimento inválido!");
  }
};

onMounted(() => {
  fetchGame();

  socket.emit("join_game", gameId);

  socket.on("move_made", (data) => {
    boardState.value = data.board_state;
    currentTurn.value = data.current_turn === 1 ? "white" : "black";
  });
});

onUnmounted(() => {
  socket.disconnect();
});

// Desistir
const resign = () => {
  if (confirm("Tens a certeza de que queres desistir da partida?")) {
    alert("Desististe do jogo.");
    // Aqui podes adicionar o axios.post para a rota /resign
  }
};

// Oferecer empate
const offerDraw = () => {
  alert("Proposta de empate enviada ao oponente.");
};
</script>

<template>
  <div class="max-w-5xl mx-auto space-y-6">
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
      <!-- Jogador 2 -->
      <div class="lg:col-span-1 bg-white p-4 rounded-xl border shadow-sm space-y-4">
        <div class="flex items-center space-x-3">
          <div
            class="w-10 h-10 rounded-full bg-slate-900 text-white flex items-center justify-center font-bold text-sm"
          >
            P
          </div>

          <div>
            <h3 class="font-bold text-sm text-slate-800">
              {{ playerBlack.name }}
            </h3>

            <p class="text-xs text-slate-400">Rating: {{ playerBlack.rating }} pts</p>
          </div>
        </div>

        <div
          class="flex items-center justify-between text-xs pt-2 border-t text-slate-600"
        >
          <span>Tempo Restante:</span>

          <span class="font-mono font-bold text-slate-800 bg-slate-100 px-2 py-1 rounded">
            {{ playerBlack.time }}
          </span>
        </div>

        <div class="flex items-center justify-between text-xs text-slate-600">
          <span>Peças Capturadas:</span>

          <span class="font-bold text-slate-800"> {{ playerBlack.captured }} / 12 </span>
        </div>
      </div>

      <!-- Tabuleiro -->
      <div class="lg:col-span-2 flex justify-center">
        <GameBoard
          :board="boardState"
          :is-spectator="isSpectator"
          :current-turn="currentTurn"
          :my-role="myRole"
          @move="handleMove"
        />
      </div>

      <!-- Jogador 1 -->
      <div class="lg:col-span-1 bg-white p-4 rounded-xl border shadow-sm space-y-4">
        <div class="flex items-center space-x-3">
          <div
            class="w-10 h-10 rounded-full bg-slate-100 border-2 border-slate-300 text-slate-800 flex items-center justify-center font-bold text-sm"
          >
            B
          </div>

          <div>
            <h3 class="font-bold text-sm text-slate-800">
              {{ playerWhite.name }}
            </h3>

            <p class="text-xs text-slate-400">Rating: {{ playerWhite.rating }} pts</p>
          </div>
        </div>

        <div
          class="flex items-center justify-between text-xs pt-2 border-t text-slate-600"
        >
          <span>Tempo Restante:</span>

          <span class="font-mono font-bold text-slate-800 bg-slate-100 px-2 py-1 rounded">
            {{ playerWhite.time }}
          </span>
        </div>

        <div class="flex items-center justify-between text-xs text-slate-600">
          <span>Peças Capturadas:</span>

          <span class="font-bold text-slate-800"> {{ playerWhite.captured }} / 12 </span>
        </div>

        <!-- Ações apenas para jogadores -->
        <div v-if="!isSpectator" class="pt-4 border-t space-y-2">
          <button
            @click="offerDraw"
            class="w-full py-1.5 text-xs font-semibold rounded bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors"
          >
            Oferecer Empate
          </button>

          <button
            @click="resign"
            class="w-full py-1.5 text-xs font-semibold rounded bg-rose-50 hover:bg-rose-100 text-rose-700 transition-colors"
          >
            Desistir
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
  </div>
</template>
