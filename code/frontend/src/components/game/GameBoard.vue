<script setup>
import { ref } from "vue";

// 1. Receber o tabuleiro do GamePage.vue
const props = defineProps({
  board: {
    type: Array,
    required: true,
  },
  isSpectator: {
    type: Boolean,
    default: true,
  },
  currentTurn: {
    type: String,
    default: "white",
  },
  myRole: {
    type: String,
    default: "spectator",
  },
});

// 2. Emitir evento para o GamePage quando o jogador faz uma jogada
const emit = defineEmits(["move"]);

// 3. Guardar a peça selecionada
const selectedSquare = ref(null);

// Função para determinar a cor da casa
const isDarkSquare = (row, col) => {
  return (row + col) % 2 === 1;
};

// 4. Lógica de clique
const handleSquareClick = (row, col) => {
  if (props.isSpectator) return; // Espetadores não jogam
  if (!props.board || props.board.length === 0) return; // Tabuleiro ainda não carregou

  const piece = props.board[row][col];

  // Se não houver peça selecionada, tenta selecionar
  if (!selectedSquare.value) {
    const isWhiteTurn = props.currentTurn === "white";
    const isBlackTurn = props.currentTurn === "black";

    // 1 e 2 = Brancas. -1 e -2 = Pretas.
    const isMyPiece = (isWhiteTurn && piece > 0) || (isBlackTurn && piece < 0);

    if (isMyPiece) {
      selectedSquare.value = { row, col };
    }
    return;
  }

  // Se já houver peça selecionada, tenta mover
  const fromRow = selectedSquare.value.row;
  const fromCol = selectedSquare.value.col;

  // Se clicar na mesma peça, deseleciona
  if (fromRow === row && fromCol === col) {
    selectedSquare.value = null;
    return;
  }

  // Envia a jogada para o GamePage.vue
  emit(
    "move",
    { row: fromRow, col: fromCol }, // Origem
    { row, col } // Destino
  );

  // Limpa a seleção
  selectedSquare.value = null;
};
</script>

<template>
  <div class="flex flex-col items-center space-y-4 w-full">
    <!-- Tabuleiro 8x8 usando Array Bidimensional (linhas e colunas) -->
    <div
      class="grid grid-cols-8 border-4 border-amber-900 rounded-lg overflow-hidden shadow-2xl w-full max-w-[600px] aspect-square transition-transform duration-500"
      :class="{ 'rotate-180': myRole === 'black' }"
    >
      <!-- Ciclo das Linhas -->
      <div v-for="(rowArray, rowIndex) in board" :key="rowIndex" class="contents">
        <!-- Ciclo das Colunas -->
        <div
          v-for="(piece, colIndex) in rowArray"
          :key="colIndex"
          @click="handleSquareClick(rowIndex, colIndex)"
          class="flex items-center justify-center aspect-square cursor-pointer transition-colors select-none relative"
          :class="[
            isDarkSquare(rowIndex, colIndex) ? 'bg-amber-800' : 'bg-amber-100',
            selectedSquare &&
            selectedSquare.row === rowIndex &&
            selectedSquare.col === colIndex
              ? 'ring-4 ring-yellow-400 ring-inset'
              : '',
          ]"
        >
          <div
            :class="{ 'rotate-180': myRole === 'black' }"
            class="w-4/5 h-4/5 flex items-center justify-center"
          >
            <!-- Peça Branca (1 = Peão, 2 = Dama) -->
            <div
              v-if="piece === 1 || piece === 2"
              class="w-4/5 h-4/5 rounded-full bg-slate-100 border-4 border-slate-300 shadow-md flex items-center justify-center"
            >
              <!-- Coroa para a Dama -->
              <span v-if="piece === 2" class="text-xl">👑</span>
              <div v-else class="w-2/3 h-2/3 rounded-full border border-slate-300"></div>
            </div>

            <!-- Peça Preta (-1 = Peão, -2 = Dama) -->
            <div
              v-if="piece === -1 || piece === -2"
              class="w-4/5 h-4/5 rounded-full bg-slate-900 border-4 border-slate-700 shadow-md flex items-center justify-center"
            >
              <!-- Coroa para a Dama -->
              <span v-if="piece === -2" class="text-xl">👑</span>
              <div v-else class="w-2/3 h-2/3 rounded-full border border-slate-700"></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Informação da casa selecionada -->
    <p v-if="selectedSquare !== null" class="text-sm text-slate-500">
      Peça selecionada na linha {{ selectedSquare.row + 1 }}, coluna
      {{ selectedSquare.col + 1 }}
    </p>
  </div>
</template>
