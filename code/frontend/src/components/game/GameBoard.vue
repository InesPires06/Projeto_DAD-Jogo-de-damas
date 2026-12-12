<script setup>
import { ref, computed } from "vue";

const props = defineProps({
  board: { type: Array, required: true },
  isSpectator: { type: Boolean, default: true },
  currentTurn: { type: String, default: "white" },
  myRole: { type: String, default: "spectator" },
  validMoves: { type: Array, default: () => [] },
  isGameOver: { type: Boolean, default: false },
});

const emit = defineEmits(["move", "piece-selected"]);

const selectedSquare = ref(null);
const previewBoard = ref(null);
const pendingOrigin = ref(null);

const isDarkSquare = (row, col) => (row + col) % 2 === 1;

const flatDestinations = computed(() => {
  let dests = [];
  props.validMoves.forEach((move) => {
    move.path.forEach((p) => dests.push({ row: p.row, col: p.col }));
    dests.push({ row: move.to_row, col: move.to_col });
  });
  return Array.from(new Set(dests.map(JSON.stringify))).map(JSON.parse);
});

const handleSquareClick = (row, col) => {
  if (props.isSpectator || props.isGameOver) return;
  
  const currentBoard = previewBoard.value || props.board;
  if (!currentBoard || currentBoard.length === 0) return;

  const clickedPiece = currentBoard[row][col];
  const isMyTurn =
    (props.currentTurn === "white" && props.myRole === "white") ||
    (props.currentTurn === "black" && props.myRole === "black");
  const isMyPiece =
    (props.myRole === "white" && clickedPiece > 0) ||
    (props.myRole === "black" && clickedPiece < 0);

  if (selectedSquare.value) {
    const fromRow = selectedSquare.value.row;
    const fromCol = selectedSquare.value.col;

    if (fromRow === row && fromCol === col && !previewBoard.value) {
      selectedSquare.value = null;
      emit("piece-selected", { row: null, col: null });
      return;
    }

    const isTargetValid = flatDestinations.value.some(
      (m) => m.row === row && m.col === col
    );
    if (isTargetValid) {
      const isFinalMove = props.validMoves.some(
        (m) => m.to_row === row && m.to_col === col
      );

      if (isFinalMove) {
        const origin = pendingOrigin.value || selectedSquare.value;
        emit("move", origin, { row, col });
        selectedSquare.value = null;
        previewBoard.value = null;
        pendingOrigin.value = null;
      } else {
        if (!previewBoard.value) {
          previewBoard.value = JSON.parse(JSON.stringify(props.board));
          pendingOrigin.value = { row: fromRow, col: fromCol };
        }
        const moveObj = props.validMoves.find((m) =>
          m.path.some((p) => p.row === row && p.col === col)
        );
        const step = moveObj.path.find((p) => p.row === row && p.col === col);

        const piece = previewBoard.value[fromRow][fromCol];
        previewBoard.value[fromRow][fromCol] = 0;
        previewBoard.value[step.captured_row][step.captured_col] = 0;
        previewBoard.value[row][col] = piece;

        selectedSquare.value = { row, col };
      }
      return;
    }

    if (clickedPiece !== 0 && isMyPiece && isMyTurn) {
      previewBoard.value = null;
      pendingOrigin.value = null;
      selectedSquare.value = { row, col };
      emit("piece-selected", { row, col });
    } else {
      selectedSquare.value = null;
      previewBoard.value = null;
      pendingOrigin.value = null;
      emit("piece-selected", { row: null, col: null });
    }
  } else {
    if (clickedPiece !== 0 && isMyPiece && isMyTurn) {
      selectedSquare.value = { row, col };
      emit("piece-selected", { row, col });
    }
  }
};
</script>

<template>
  <div class="flex flex-col items-center space-y-4 w-full">
    <div
      class="grid grid-cols-8 border-4 border-amber-900 rounded-lg overflow-hidden shadow-2xl w-full max-w-[600px] aspect-square transition-transform duration-500"
      :class="{ 'rotate-180': myRole === 'black' }"
    >
      <div
        v-for="(rowArray, rowIndex) in previewBoard || board"
        :key="rowIndex"
        class="contents"
      >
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
            v-if="flatDestinations.some((m) => m.row === rowIndex && m.col === colIndex)"
            class="w-1/3 h-1/3 rounded-full bg-emerald-500/60 absolute z-10 shadow-sm"
          ></div>

          <div
            :class="{ 'rotate-180': myRole === 'black' }"
            class="w-4/5 h-4/5 flex items-center justify-center z-20"
          >
            <!-- Peça Branca -->
            <div
              v-if="piece === 1 || piece === 2"
              class="w-full h-full rounded-full bg-slate-100 border-4 border-slate-300 shadow-md flex items-center justify-center"
            >
              <span v-if="piece === 2" class="text-xl">👑</span>
              <div v-else class="w-2/3 h-2/3 rounded-full border border-slate-300"></div>
            </div>
            <!-- Peça Preta -->
            <div
              v-if="piece === -1 || piece === -2"
              class="w-full h-full rounded-full bg-slate-900 border-4 border-slate-700 shadow-md flex items-center justify-center"
            >
              <span v-if="piece === -2" class="text-xl text-white">👑</span>
              <div v-else class="w-2/3 h-2/3 rounded-full border border-slate-700"></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
