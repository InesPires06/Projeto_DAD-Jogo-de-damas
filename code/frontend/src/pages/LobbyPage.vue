<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const authStore = useAuthStore()

// Jogos simulados
const games = ref([
  {
    id: 1,
    player1: 'Maria Silva',
    player2: null,
    type: 'Casual',
    status: 'Waiting',
    entryFee: 0
  },
  {
    id: 2,
    player1: 'João Santos',
    player2: null,
    type: 'Competitivo',
    status: 'Waiting',
    entryFee: 5
  },
  {
    id: 3,
    player1: 'Ana Costa',
    player2: 'Rui Oliveira',
    type: 'Competitivo',
    status: 'Playing',
    entryFee: 10
  }
])

// Criar jogo: quem cria fica como Jogador 1
const createGame = () => {
  const newId = Math.max(0, ...games.value.map(game => game.id)) + 1

  const newGame = {
    id: newId,
    player1: authStore.displayName,
    player2: null,
    type: 'Casual',
    status: 'Waiting',
    entryFee: 0
  }

  games.value.push(newGame)

  router.push({
    path: `/game/${newId}`,
    state: {
      game: { ...newGame },
      role: 'player1'
    }
  })
}

// Entrar ou assistir a um jogo
const joinGame = (gameId) => {
  const game = games.value.find(g => g.id === gameId)

  if (!game) {
    console.error('Jogo não encontrado:', gameId)
    return
  }

  // Se o jogo já está ocupado, entra como espectador
  if (game.status === 'Playing' || game.player2) {
    router.push({
      path: `/game/${gameId}`,
      state: {
        game: { ...game },
        role: 'spectator'
      }
    })

    return
  }

  // Se está à espera de oponente, entra como Jogador 2
  game.player2 = authStore.displayName
  game.status = 'Playing'

  router.push({
    path: `/game/${gameId}`,
    state: {
      game: { ...game },
      role: 'player2'
    }
  })
}
</script>

<template>
  <div class="space-y-6">

    <!-- Cabeçalho do Salão -->
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">
          Salão de Jogos
        </h1>

        <p class="text-sm text-slate-500">
          Encontra uma partida aberta ou cria o teu próprio jogo de Damas.
        </p>
      </div>

      <button
        @click="createGame"
        class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-lg shadow transition-colors"
      >
        + Criar Jogo
      </button>
    </div>

    <!-- Lista de jogos -->
    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">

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
              :class="game.type === 'Competitivo'
                ? 'bg-amber-100 text-amber-800'
                : 'bg-blue-100 text-blue-800'"
            >
              {{ game.type }}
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
                {{ game.player1 }}
              </span>
            </p>

            <p class="text-sm font-semibold text-slate-700">
              Jogador 2:

              <span
                class="font-normal"
                :class="!game.player2 ? 'text-amber-600 italic' : ''"
              >
                {{ game.player2 || 'À espera de oponente...' }}
              </span>
            </p>

          </div>
        </div>

        <!-- Aposta e botão -->
        <div class="mt-4 pt-3 border-t flex items-center justify-between">

          <span class="text-xs text-slate-500">
            Aposta:
            <strong class="text-slate-800">
              {{ game.entryFee }} moedas
            </strong>
          </span>

          <button
            @click="joinGame(game.id)"
            class="px-3 py-1.5 text-xs font-semibold rounded text-white transition-colors"
            :class="game.status === 'Waiting' && !game.player2
              ? 'bg-emerald-600 hover:bg-emerald-500'
              : 'bg-slate-600 hover:bg-slate-500'"
          >
            {{ game.status === 'Waiting' && !game.player2
              ? 'Entrar no Jogo'
              : 'Assistir' }}
          </button>

        </div>

      </div>
    </div>
  </div>
</template>