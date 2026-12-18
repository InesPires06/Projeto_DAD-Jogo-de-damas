<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import { io } from "socket.io-client";
import axios from "axios";
import GameBoard from "@/components/game/GameBoard.vue";

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const gameId = route.params.id;
const socket = io(import.meta.env.VITE_WS_URL);

const playerWhite = ref({ name: "...", rating: 0, captured: 0 });
const playerBlack = ref({ name: "...", rating: 0, captured: 0 });

const currentTurn = ref("white");
const isSpectator = ref(true);
const currentPlayer = ref("Espectador");
const boardState = ref([]);
const myRole = ref("spectator");
const validMoves = ref([]);

const gameWinner = ref(null);
const errorMessage = ref("");
const showResignModal = ref(false);
const gameStatus = ref("Pending");
const isLoading = ref(true);

const drawOffered = ref(false);
const drawOfferReceived = ref(false);
const drawMessage = ref("");

const timeLeftP1 = ref(600);
const timeLeftP2 = ref(600);
let timerInterval = null;

const isTournamentGame = ref(false);
const isBotGame = ref(false);
const botThinking = ref(false);

const isWaitingForOpponent = computed(() => {
  return !isLoading.value && gameStatus.value === "Pending" && !isBotGame.value;
});

const canMovePieces = computed(() => {
  return (
    !isLoading.value &&
    !isSpectator.value &&
    !isWaitingForOpponent.value &&
    gameStatus.value === "Playing" &&
    !gameWinner.value &&
    !botThinking.value &&
    myRole.value === currentTurn.value
  );
});

const showError = (msg) => {
  errorMessage.value = msg;
  setTimeout(() => {
    errorMessage.value = "";
  }, 3000);
};

const winnerMessage = (data, isBot = false) => {
  const reason = data.end_reason || "";
  let reasonText = "";

  if (reason === "blocked") reasonText = " (O adversário ficou bloqueado!)";
  else if (reason === "no_pieces") reasonText = " (O adversário ficou sem peças!)";
  else if (reason === "timeout") reasonText = " (Tempo esgotado!)";
  else if (reason === "draw_20_moves") reasonText = " (Lei dos 20 lances sem progresso)";
  else if (reason === "draw_forcada")
    reasonText = " (Forçada: 3 damas vs 1 dama em 12 lances)";
  else if (reason === "draw_repetition") reasonText = " (Repetição tripla da posição)";
  else if (reason === "agreement") reasonText = " (Acordo mútuo)";

  if (data.is_draw || reason.startsWith("draw_") || reason === "agreement") {
    const tiebreakText = isTournamentGame.value ? " — Avançam as peças pretas." : "";
    return "🤝 A partida terminou empatada!" + reasonText + tiebreakText;
  }
  if (data.winner_id == authStore.user?.id) {
    return "🎉 Parabéns! Ganhaste!" + reasonText;
  }
  return (isBot ? "😢 O bot ganhou." : "😢 O teu adversário ganhou.") + reasonText;
};

const formatTime = (sec) => {
  const total = Math.floor(sec);
  const m = Math.floor(total / 60)
    .toString()
    .padStart(2, "0");
  const s = (total % 60).toString().padStart(2, "0");
  return `${m}:${s}`;
};

const checkTimeout = async () => {
  if (gameStatus.value !== "Playing") return;

  try {
    const res = await axios.post(
      `${import.meta.env.VITE_API_URL}/api/games/${gameId}/check-timeout`
    );
    if (res.data.status === "Ended") {
      if (timerInterval) clearInterval(timerInterval);
      if (res.data.winner_id == authStore.user?.id) {
        gameWinner.value = "🎉 Ganhaste! O adversário esgotou o tempo.";
      } else {
        gameWinner.value = "😢 Esgotaste o tempo. O adversário ganhou.";
      }
      gameStatus.value = "Ended";
    } else if (res.data.time_left !== undefined && res.data.last_move_at) {
      const remaining = Math.max(0, Math.floor(res.data.time_left));
      if (currentTurn.value === "white") {
        timeLeftP1.value = remaining;
      } else {
        timeLeftP2.value = remaining;
      }
      if (remaining > 0) {
        startCountdown(res.data.last_move_at, 0);
      }
    }
  } catch (e) {
    console.error("Erro no check-timeout:", e);
  }
};

const startCountdown = (lastMoveAt, initialElapsed = 0) => {
  if (timerInterval) clearInterval(timerInterval);

  // Só arranca quando o jogo está a decorrer e já houve o 1.º movimento
  if (!lastMoveAt || gameStatus.value !== "Playing") {
    return;
  }

  // Contra o bot, o relógio não conta no turno do bot
  if (isBotGame.value && currentTurn.value === "black") {
    return;
  }

  const elapsed = Math.max(0, Math.floor(Number(initialElapsed) || 0));

  if (currentTurn.value === "white") {
    timeLeftP1.value = Math.max(0, Math.floor(timeLeftP1.value - elapsed));
    if (timeLeftP1.value <= 0) return checkTimeout();
  } else {
    timeLeftP2.value = Math.max(0, Math.floor(timeLeftP2.value - elapsed));
    if (timeLeftP2.value <= 0) return checkTimeout();
  }

  timerInterval = setInterval(() => {
    if (currentTurn.value === "white") {
      timeLeftP1.value = Math.max(0, timeLeftP1.value - 1);
      if (timeLeftP1.value <= 0) {
        clearInterval(timerInterval);
        checkTimeout();
      }
    } else {
      timeLeftP2.value = Math.max(0, timeLeftP2.value - 1);
      if (timeLeftP2.value <= 0) {
        clearInterval(timerInterval);
        checkTimeout();
      }
    }
  }, 1000);
};

const fetchGame = async () => {
  try {
    const response = await axios.get(
      `${import.meta.env.VITE_API_URL}/api/games/${gameId}`
    );

    const game = response.data;
    gameStatus.value = game.status;
    isBotGame.value = !!game.is_bot;
    isTournamentGame.value = game.game_type === "tournament" || Boolean(game.tournament_id);

    if (game.player1) playerWhite.value.name = game.player1.name;

    if (game.player2) {
      playerBlack.value.name = game.player2.name;
    } else if (game.is_bot) {
      playerBlack.value.name = "🤖 Bot";
    } else {
      playerBlack.value.name = "À espera de oponente...";
    }

    currentTurn.value = game.current_turn === 1 ? "white" : "black";
    boardState.value = game.board_state;

    timeLeftP1.value = Math.floor(game.time_left_p1 ?? 600);
    timeLeftP2.value = Math.floor(game.time_left_p2 ?? 600);
    startCountdown(game.last_move_at, game.elapsed_seconds ?? 0); // null → não arranca timer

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

    if (game.draw_offered_by) {
      drawOffered.value = game.draw_offered_by == myId;
      drawOfferReceived.value = game.draw_offered_by != myId;
    }

    if (game.status === "Ended") {
      gameWinner.value = winnerMessage(game, game.is_bot);
    }
  } catch (error) {
    console.error("Erro ao carregar jogo:", error);
  } finally {
    isLoading.value = false;
  }
};

const fetchValidMoves = async (row, col) => {
  if (!canMovePieces.value) {
    validMoves.value = [];
    return;
  }

  try {
    const response = await axios.post(
      `${import.meta.env.VITE_API_URL}/api/games/${gameId}/valid-moves`,
      { from_row: row, from_col: col }
    );
    validMoves.value = response.data;
  } catch (error) {
    console.error("Erro ao obter jogadas válidas:", error);
    validMoves.value = [];
  }
};

const onPieceSelected = (pos) => {
  if (!canMovePieces.value) {
    validMoves.value = [];
    return;
  }
  if (pos.row === null) {
    validMoves.value = [];
  } else {
    fetchValidMoves(pos.row, pos.col);
  }
};

const handleMove = async (from, to) => {
  if (!canMovePieces.value) {
    validMoves.value = [];
    return;
  }
  validMoves.value = [];

  try {
    const response = await axios.post(
      `${import.meta.env.VITE_API_URL}/api/games/${gameId}/move`,
      {
        from_row: from.row,
        from_col: from.col,
        to_row: to.row,
        to_col: to.col,
      }
    );

    if (response.data.bot_move) {
      if (timerInterval) clearInterval(timerInterval);

      // Mostrar movimento humano primeiro
      boardState.value = response.data.board_after_human;
      currentTurn.value = "black"; // vez do bot

      // "A pensar" 800ms
      botThinking.value = true;
      await new Promise((r) => setTimeout(r, 800));
      botThinking.value = false;

      // Animar movimento do bot
      await animateBotMove(
        response.data.board_after_human,
        response.data.bot_move,
        response.data.board_state
      );

      currentTurn.value = response.data.current_turn === 1 ? "white" : "black";
      if (response.data.time_left_p1 !== undefined)
        timeLeftP1.value = Math.floor(response.data.time_left_p1);
      if (response.data.time_left_p2 !== undefined)
        timeLeftP2.value = Math.floor(response.data.time_left_p2);

      if (response.data.is_game_over) {
        gameStatus.value = "Ended";
         gameWinner.value = winnerMessage(response.data, true);
      } else {
        startCountdown(response.data.last_move_at, response.data.elapsed_seconds ?? 0);
      }
    } else {
      boardState.value = response.data.board_state;
      currentTurn.value = response.data.current_turn === 1 ? "white" : "black";
      if (response.data.time_left_p1 !== undefined)
        timeLeftP1.value = Math.floor(response.data.time_left_p1);
      if (response.data.time_left_p2 !== undefined)
        timeLeftP2.value = Math.floor(response.data.time_left_p2);

      if (response.data.is_game_over) {
        if (timerInterval) clearInterval(timerInterval);
        gameStatus.value = "Ended";
        gameWinner.value = winnerMessage(response.data, isBotGame.value); 
      } else {
        startCountdown(response.data.last_move_at, response.data.elapsed_seconds ?? 0);
      }
    }
  } catch (error) {
    showError(
      error.response?.data?.error ||
        (error.response?.status === 422
          ? "Movimento inválido!"
          : "Erro no servidor ao processar o movimento.")
    );
  }
};

const offerDraw = async () => {
  try {
    await axios.post(`${import.meta.env.VITE_API_URL}/api/games/${gameId}/offer-draw`);

    drawOffered.value = true;
    drawMessage.value = "Proposta de empate enviada ao adversário.";
  } catch (error) {
    showError(error.response?.data?.error || "Erro ao oferecer empate.");
  }
};

const respondDraw = async (accept) => {
  try {
    await axios.post(`${import.meta.env.VITE_API_URL}/api/games/${gameId}/respond-draw`, {
      accept,
    });

    drawOfferReceived.value = false;

    if (accept) {
      if (timerInterval) clearInterval(timerInterval);
      drawMessage.value = "";
      gameStatus.value = "Ended";
      gameWinner.value = "🤝 A partida terminou empatada!";
    } else {
      drawMessage.value = "Recusaste a proposta de empate.";
    }
  } catch (error) {
    showError(error.response?.data?.error || "Erro ao responder ao empate.");
  }
};

onMounted(() => {
  fetchGame();
  socket.emit("join_game", gameId);

  socket.on("move_made", (data) => {
    if (isBotGame.value) return;
    boardState.value = data.board_state;
    currentTurn.value = data.current_turn === 1 ? "white" : "black";
    validMoves.value = [];

    if (data.time_left_p1 !== undefined) timeLeftP1.value = Math.floor(data.time_left_p1);
    if (data.time_left_p2 !== undefined) timeLeftP2.value = Math.floor(data.time_left_p2);
    startCountdown(data.last_move_at, data.elapsed_seconds ?? 0);
  });

  socket.on("game_started", (data) => {
    if (data.player2_name) playerBlack.value.name = data.player2_name;
    gameStatus.value = data.status || "Playing";
    if (data.board_state) boardState.value = data.board_state;
    if (data.current_turn !== undefined)
      currentTurn.value = data.current_turn === 1 ? "white" : "black";
    validMoves.value = [];

    if (data.time_left_p1 !== undefined) timeLeftP1.value = Math.floor(data.time_left_p1);
    if (data.time_left_p2 !== undefined) timeLeftP2.value = Math.floor(data.time_left_p2);
    startCountdown(data.last_move_at, 0); // null → ainda não arranca
  });

  socket.on("draw_offered", (data) => {
    if (String(data.game_id) !== String(gameId)) return;
    if (String(data.draw_offered_by) === String(authStore.user?.id)) return;
    drawOfferReceived.value = true;
    drawOffered.value = false;
    const proposer = data.draw_offered_by_name || "O adversário";
    drawMessage.value = `${proposer} propôs um empate!`;
  });

  socket.on("draw_declined", (data) => {
    if (String(data.game_id) !== String(gameId)) return;
    drawOffered.value = false;
    drawOfferReceived.value = false;
    drawMessage.value = "O adversário recusou o empate.";
  });

  socket.on("game_over", (data) => {
    if (isBotGame.value) return;
    authStore.fetchUser();
    gameStatus.value = "Ended";
    drawOffered.value = false;
    drawOfferReceived.value = false;
    if (timerInterval) clearInterval(timerInterval);

    gameWinner.value = winnerMessage(data, false);
  });

});

onUnmounted(() => {
  if (timerInterval) clearInterval(timerInterval);
  socket.off("move_made");
  socket.off("game_started");
  socket.off("draw_offered");
  socket.off("draw_declined");
  socket.off("game_over");
  socket.disconnect();
});

const confirmResign = async () => {
  try {
    if (gameStatus.value === "Pending") {
      await axios.delete(`${import.meta.env.VITE_API_URL}/api/games/${gameId}`);

      showResignModal.value = false;
      router.push("/lobby");
      return;
    }

    await axios.post(`${import.meta.env.VITE_API_URL}/api/games/${gameId}/resign`);

    if (timerInterval) clearInterval(timerInterval);
    showResignModal.value = false;
    gameStatus.value = "Ended";
    gameWinner.value = "Desististe. O adversário ganhou o jogo.";
  } catch (error) {
    showResignModal.value = false;
    showError(error.response?.data?.error || "Erro ao desistir.");
  }
};

const animateBotMove = async (startBoard, botMove, finalBoard) => {
  if (!botMove.path || botMove.path.length === 0) {
    await new Promise((r) => setTimeout(r, 400));
    boardState.value = finalBoard;
    return;
  }
  let board = JSON.parse(JSON.stringify(startBoard));
  let currentPos = { row: botMove.from_row, col: botMove.from_col };
  const piece = board[currentPos.row][currentPos.col];
  for (let i = 0; i < botMove.path.length; i++) {
    const step = botMove.path[i];
    board[currentPos.row][currentPos.col] = 0;
    board[step.captured_row][step.captured_col] = 0;
    let placedPiece = piece;
    if (i === botMove.path.length - 1) {
      if (piece === 1 && step.row === 0) placedPiece = 2;
      if (piece === -1 && step.row === 7) placedPiece = -2;
    }
    board[step.row][step.col] = placedPiece;
    boardState.value = JSON.parse(JSON.stringify(board));
    currentPos = { row: step.row, col: step.col };
    await new Promise((r) => setTimeout(r, 400));
  }
  boardState.value = finalBoard;
};
</script>

<template>
  <div class="max-w-5xl mx-auto space-y-6">
    <div
      v-if="errorMessage"
      class="bg-rose-100 border border-rose-400 text-rose-700 px-4 py-3 rounded-xl shadow-sm"
    >
      <strong class="font-bold">Ops!</strong> {{ errorMessage }}
    </div>

    <div
      v-if="gameWinner"
      class="bg-amber-500 text-white font-bold p-6 rounded-xl text-center text-xl shadow-lg"
    >
      <p>{{ gameWinner }}</p>
      <RouterLink
        to="/lobby"
        class="inline-block mt-4 px-6 py-2 bg-white text-amber-700 rounded-lg"
      >
        Voltar ao Lobby
      </RouterLink>
    </div>

    <div
      v-if="drawMessage"
      class="bg-blue-100 border border-blue-300 text-blue-800 px-4 py-3 rounded-xl text-center"
    >
      {{ drawMessage }}
    </div>

    <div
      v-if="drawOfferReceived && !drawOffered && !isSpectator && gameStatus === 'Playing'"
      class="bg-amber-100 border border-amber-300 p-5 rounded-xl text-center space-y-3"
    >
      <h3 class="font-bold text-lg">🤝 Proposta de empate!</h3>
      <p class="text-sm text-slate-700">
        O teu adversário propôs terminar a partida em empate.
      </p>
      <div class="flex justify-center gap-3">
        <button
          @click="respondDraw(true)"
          class="px-5 py-2 bg-emerald-600 text-white rounded-lg"
        >
          Aceitar
        </button>
        <button
          @click="respondDraw(false)"
          class="px-5 py-2 bg-rose-600 text-white rounded-lg"
        >
          Recusar
        </button>
      </div>
    </div>

    <div
      class="flex flex-wrap items-center justify-between gap-4 bg-white p-4 rounded-xl border shadow-sm"
    >
      <div class="flex items-center space-x-3">
        <span class="px-3 py-1 bg-amber-100 text-amber-900 font-bold rounded-lg text-sm"
          >Partida #{{ gameId }}</span
        >
        <span
          class="text-xs font-semibold px-2.5 py-1 rounded-full"
          :class="
            isWaitingForOpponent
              ? 'bg-amber-100 text-amber-800'
              : 'bg-emerald-100 text-emerald-800'
          "
        >
          {{
            isSpectator
              ? "A assistir"
              : isWaitingForOpponent
              ? "À espera de adversário"
              : "Em Direto"
          }}
        </span>
      </div>
      <div
        class="flex items-center space-x-2 px-4 py-1.5 rounded-full border bg-slate-50"
      >
        <span class="text-xs font-medium text-slate-500">Turno Atual:</span>
        <span
          class="text-xs font-bold px-2 py-0.5 rounded uppercase"
          :class="
            botThinking
              ? 'bg-purple-200 text-purple-800 animate-pulse'
              : currentTurn === 'white'
              ? 'bg-slate-200 text-slate-800'
              : 'bg-slate-900 text-white'
          "
        >
          {{
            botThinking
              ? "🤖 Bot a jogar..."
              : currentTurn === "white"
              ? "Peças Brancas"
              : "Peças Pretas"
          }}
        </span>
      </div>
      <RouterLink to="/lobby" class="text-xs font-medium text-slate-600"
        >← Voltar ao Lobby</RouterLink
      >
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6 items-start">
      <div class="lg:col-span-1 bg-white p-4 rounded-xl border shadow-sm space-y-4">
        <div class="flex items-center space-x-3">
          <div
            class="w-10 h-10 rounded-full bg-slate-900 text-white flex items-center justify-center font-bold"
          >
            {{ myRole === "white" ? "P" : "B" }}
          </div>
          <div>
            <h3 class="font-bold text-sm text-slate-800">
              {{ myRole === "white" ? playerBlack.name : playerWhite.name }}
            </h3>
            <p class="text-xs text-slate-400">
              Rating:
              {{ myRole === "white" ? playerBlack.rating : playerWhite.rating }} pts
            </p>
          </div>
        </div>
        <div
          v-if="!isBotGame || myRole !== 'white'"
          class="flex items-center justify-between text-xs pt-2 border-t text-slate-600"
        >
          <span>Tempo Restante:</span>
          <span class="font-mono font-bold bg-slate-100 px-2 py-1 rounded">
            {{ myRole === "white" ? formatTime(timeLeftP2) : formatTime(timeLeftP1) }}
          </span>
        </div>
      </div>

      <div class="lg:col-span-2 flex justify-center">
        <div class="relative w-full flex justify-center">
          <div
            class="w-full flex justify-center"
            :class="{
              'pointer-events-none select-none': !canMovePieces,
              'opacity-60': isWaitingForOpponent,
            }"
          >
            <GameBoard
              :board="boardState"
              :is-spectator="isSpectator || isWaitingForOpponent"
              :current-turn="currentTurn"
              :my-role="myRole"
              :valid-moves="validMoves"
              :is-game-over="!!gameWinner"
              @move="handleMove"
              @piece-selected="onPieceSelected"
            />
          </div>

          <div
            v-if="isWaitingForOpponent"
            class="absolute inset-0 flex items-center justify-center rounded-xl bg-black/35"
          >
            <div
              class="bg-slate-900/90 text-white px-5 py-3 rounded-xl text-sm font-semibold shadow-lg text-center mx-4"
            >
              ⏳ A aguardar que outro jogador entre...
            </div>
          </div>
        </div>
      </div>

      <div class="lg:col-span-1 bg-white p-4 rounded-xl border shadow-sm space-y-4">
        <div class="flex items-center space-x-3">
          <div
            class="w-10 h-10 rounded-full bg-slate-100 border-2 border-slate-300 text-slate-800 flex items-center justify-center font-bold"
          >
            {{ myRole === "white" ? "B" : "P" }}
          </div>
          <div>
            <h3 class="font-bold text-sm text-slate-800">
              {{ myRole === "white" ? playerWhite.name : playerBlack.name }}
            </h3>
            <p class="text-xs text-slate-400">
              Rating:
              {{ myRole === "white" ? playerWhite.rating : playerBlack.rating }} pts
            </p>
          </div>
        </div>
        <div
          v-if="!isBotGame || myRole === 'white'"
          class="flex items-center justify-between text-xs pt-2 border-t text-slate-600"
        >
          <span>Tempo Restante:</span>
          <span class="font-mono font-bold bg-slate-100 px-2 py-1 rounded">
            {{ myRole === "white" ? formatTime(timeLeftP1) : formatTime(timeLeftP2) }}
          </span>
        </div>

        <div
          v-if="!isSpectator && gameStatus !== 'Ended'"
          class="pt-4 border-t space-y-2"
        >
          <button
            v-if="
              !isBotGame && !isTournamentGame && gameStatus === 'Playing' && !drawOffered && !drawOfferReceived
            "
            @click="offerDraw"
            class="w-full py-1.5 text-xs font-semibold rounded bg-slate-100 hover:bg-slate-200 text-slate-700"
          >
            Oferecer Empate
          </button>
          <p
            v-if="isTournamentGame && gameStatus === 'Playing'"
            class="text-xs text-center text-purple-700"
          >
            Torneio: em caso de empate, avançam as pretas.
          </p>
          <p v-if="drawOffered" class="text-xs text-center text-amber-700">
            Proposta de empate enviada ao adversário.
          </p>
          <button
            @click="showResignModal = true"
            class="w-full py-1.5 text-xs font-semibold rounded bg-rose-50 hover:bg-rose-100 text-rose-700"
          >
            {{ gameStatus === "Pending" ? "Cancelar jogo" : "Desistir" }}
          </button>
        </div>
      </div>
    </div>

    <p class="text-xs text-slate-500 text-center">
      {{
        isSpectator
          ? "Estás a assistir a esta partida."
          : "Estás a jogar como: " + currentPlayer
      }}
    </p>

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
