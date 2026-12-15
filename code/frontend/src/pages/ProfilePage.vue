<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()

const formatJoinedDate = (dateString) => {
  if (!dateString) return '—'
  const parsed = new Date(dateString)
  if (Number.isNaN(parsed.getTime())) return String(dateString)
  return parsed.toLocaleDateString('pt-PT', { month: 'long', year: 'numeric' })
}

// Histórico de partidas recentes 
const matchHistory = ref([
  { id: 104, opponent: 'ESTATICO', result: 'Vitória', type: 'Competitivo', date: '03 Dez 2026', duration: '12m' },
  { id: 98, opponent: 'ESTATICO', result: 'Derrota', type: 'Competitivo', date: '01 Dez 2026', duration: '18m' },
  { id: 85, opponent: 'ESTATICO', result: 'Vitória', type: 'Casual', date: '28 Nov 2026', duration: '08m' },
  { id: 72, opponent: 'ESTATICO', result: 'Empate', type: 'Competitivo', date: '25 Nov 2026', duration: '25m' }
])

const computedHistoryStats = computed(() => {
  let wins = 0
  let losses = 0
  let draws = 0

  for (const match of matchHistory.value) {
    if (match.result === 'Vitória') wins++
    else if (match.result === 'Derrota') losses++
    else if (match.result === 'Empate') draws++
  }

  return {
    played: matchHistory.value.length,
    wins,
    losses,
    draws,
  }
})

const mapUserToProfile = (rawUser = {}) => {
  const stats = rawUser.stats || {}
  const hasApiStats =
    stats.played !== undefined ||
    rawUser.games_played !== undefined ||
    stats.wins !== undefined ||
    rawUser.games_won !== undefined

  return {
    name: rawUser.name || '',
    username: rawUser.nickname || rawUser.username || '',
    email: rawUser.email || '',
    rating: rawUser.rank_points ?? rawUser.rating ?? 1000,
    joinedDate: formatJoinedDate(rawUser.created_at || rawUser.joinedDate),
    stats: hasApiStats
      ? {
          played: stats.played ?? rawUser.games_played ?? 0,
          wins: stats.wins ?? rawUser.games_won ?? 0,
          losses: stats.losses ?? rawUser.games_lost ?? 0,
          draws: stats.draws ?? rawUser.games_drawn ?? 0,
        }
      : { ...computedHistoryStats.value },
  }
}

// Dados do perfil do jogador (ligados ao authStore / API)
const user = ref(mapUserToProfile(authStore.user || {}))

const isEditing = ref(false)
const editForm = ref({
  name: user.value.name,
  email: user.value.email,
})

const startEditing = () => {
  editForm.value = {
    name: user.value.name,
    email: user.value.email,
  }
  isEditing.value = true
}

const cancelEditing = () => {
  editForm.value = {
    name: user.value.name,
    email: user.value.email,
  }
  isEditing.value = false
}

const saveProfile = () => {
  user.value.name = editForm.value.name
  user.value.email = editForm.value.email

  if (authStore.user) {
    authStore.user = {
      ...authStore.user,
      name: editForm.value.name,
      email: editForm.value.email,
    }
    localStorage.setItem('auth_user', JSON.stringify(authStore.user))
  }

  isEditing.value = false
  alert('Perfil atualizado com sucesso!')
}

watch(
  () => authStore.user,
  (newUser) => {
    if (newUser) {
      user.value = mapUserToProfile(newUser)
    }
  },
  { immediate: true }
)

onMounted(async () => {
  if (authStore.token) {
    try {
      await authStore.fetchUser()
    } catch (e) {
      // Mantém os dados em cache se a chamada falhar
    }
  }
})
</script>

<template>
  <div class="max-w-4xl mx-auto space-y-8">
    
    <!-- Cabeçalho do Perfil -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-amber-200/80 pb-6">
      <div>
        <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-amber-100/80 text-amber-900 text-xs font-semibold mb-2">
          <span>♟️ Ficha de Membro</span>
        </div>
        <h1 class="text-3xl font-serif font-bold text-amber-950">Perfil do Jogador</h1>
      </div>

      <button 
        @click="isEditing ? cancelEditing() : startEditing()"
        class="self-start sm:self-auto px-4 py-2 bg-white border border-amber-300 hover:bg-amber-50 text-amber-950 font-semibold text-xs rounded-xl shadow-sm transition-all"
      >
        {{ isEditing ? 'Cancelar Edição' : '✏️ Editar Perfil' }}
      </button>
    </div>

    <!-- CARTÃO DE PERFIL + ESTATÍSTICAS -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
      
      <!-- Detalhes do Utilizador -->
      <div class="bg-white p-6 rounded-2xl border border-amber-200/80 shadow-sm space-y-4 flex flex-col justify-between">
        <div class="space-y-3 text-center sm:text-left">
          <!-- Avatar Estilizado -->
          <div class="w-16 h-16 rounded-2xl bg-amber-800 text-amber-100 flex items-center justify-center font-serif text-2xl font-bold shadow-md mx-auto sm:mx-0">
            {{ (user.name || '?').charAt(0) }}
          </div>
          <div>
            <h2 class="text-xl font-serif font-bold text-amber-950">{{ user.name }}</h2>
            <p class="text-xs text-stone-500">@{{ user.username }}</p>
          </div>
        </div>

        <div class="pt-4 border-t border-stone-100 space-y-2 text-xs text-stone-600">
          <div class="flex justify-between">
            <span>Email:</span>
            <strong class="text-stone-800">{{ user.email }}</strong>
          </div>
          <div class="flex justify-between">
            <span>Membro desde:</span>
            <strong class="text-stone-800">{{ user.joinedDate }}</strong>
          </div>
          <div class="flex justify-between">
            <span>Pontuação ELO:</span>
            <strong class="text-amber-800 font-serif font-bold text-sm">{{ user.rating }} pts</strong>
          </div>
        </div>
      </div>

      <!-- Resumo de Desempenho (Estatísticas) -->
      <div class="md:col-span-2 bg-white p-6 rounded-2xl border border-amber-200/80 shadow-sm space-y-4">
        <h3 class="text-base font-serif font-bold text-amber-950">Estatísticas de Jogo</h3>
        
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
          <div class="bg-amber-50/50 p-4 rounded-xl border border-amber-200/60 text-center">
            <span class="text-xs text-stone-500 uppercase font-semibold">Jogos</span>
            <p class="text-2xl font-serif font-bold text-amber-950 mt-1">{{ user.stats.played }}</p>
          </div>
          <div class="bg-emerald-50/50 p-4 rounded-xl border border-emerald-200/60 text-center">
            <span class="text-xs text-emerald-700 uppercase font-semibold">Vitórias</span>
            <p class="text-2xl font-serif font-bold text-emerald-800 mt-1">{{ user.stats.wins }}</p>
          </div>
          <div class="bg-rose-50/50 p-4 rounded-xl border border-rose-200/60 text-center">
            <span class="text-xs text-rose-700 uppercase font-semibold">Derrotas</span>
            <p class="text-2xl font-serif font-bold text-rose-800 mt-1">{{ user.stats.losses }}</p>
          </div>
          <div class="bg-stone-50 p-4 rounded-xl border border-stone-200 text-center">
            <span class="text-xs text-stone-500 uppercase font-semibold">Empates</span>
            <p class="text-2xl font-serif font-bold text-stone-800 mt-1">{{ user.stats.draws }}</p>
          </div>
        </div>

        <!-- Taxa de Vitória em Barra -->
        <div class="pt-2 space-y-1">
          <div class="flex justify-between text-xs text-stone-600 font-medium">
            <span>Taxa de Vitória</span>
            <span>{{ user.stats.played > 0 ? Math.round((user.stats.wins / user.stats.played) * 100) : 0 }}%</span>
          </div>
          <div class="w-full h-2.5 bg-stone-100 rounded-full overflow-hidden border border-stone-200">
            <div 
              class="h-full bg-emerald-600 rounded-full" 
              :style="{ width: `${user.stats.played > 0 ? (user.stats.wins / user.stats.played) * 100 : 0}%` }"
            ></div>
          </div>
        </div>
      </div>

    </div>

    <!-- FORMULÁRIO DE EDIÇÃO (Visível apenas ao clicar em Editar) -->
    <div v-if="isEditing" class="bg-white p-6 rounded-2xl border border-amber-300 shadow-md space-y-4">
      <h3 class="text-base font-serif font-bold text-amber-950">Alterar Dados Pessoais</h3>
      
      <form @submit.prevent="saveProfile" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="space-y-1">
          <label class="text-xs font-semibold text-stone-700">Nome Completo</label>
          <input 
            v-model="editForm.name"
            type="text" 
            class="w-full px-3 py-2 text-sm bg-stone-50 border border-stone-300 rounded-xl"
          />
        </div>
        <div class="space-y-1">
          <label class="text-xs font-semibold text-stone-700">Endereço de Email</label>
          <input 
            v-model="editForm.email"
            type="email" 
            class="w-full px-3 py-2 text-sm bg-stone-50 border border-stone-300 rounded-xl"
          />
        </div>
        <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
          <button 
            type="button"
            @click="cancelEditing"
            class="px-4 py-2 bg-white border border-stone-300 hover:bg-stone-50 text-stone-700 font-semibold text-xs rounded-xl"
          >
            Cancelar
          </button>
          <button 
            type="submit" 
            class="px-5 py-2 bg-amber-800 hover:bg-amber-700 text-white font-bold text-xs rounded-xl shadow-sm"
          >
            Guardar Alterações
          </button>
        </div>
      </form>
    </div>

    <!-- HISTÓRICO DE PARTIDAS RECENTES -->
    <div class="bg-white rounded-2xl border border-amber-200/80 shadow-sm overflow-hidden">
      <div class="p-5 border-b border-amber-100 bg-amber-50/40 flex justify-between items-center">
        <h2 class="text-base font-serif font-bold text-amber-950">Histórico de Partidas</h2>
        <span class="text-xs text-stone-500">Últimos jogos realizados</span>
      </div>

      <div class="divide-y divide-stone-100">
        <div 
          v-for="match in matchHistory" 
          :key="match.id"
          class="p-4 flex items-center justify-between hover:bg-amber-50/20 transition-colors"
        >
          <div class="flex items-center space-x-4">
            <span 
              class="px-2.5 py-1 rounded-md text-xs font-bold"
              :class="{
                'bg-emerald-100 text-emerald-800': match.result === 'Vitória',
                'bg-rose-100 text-rose-800': match.result === 'Derrota',
                'bg-stone-100 text-stone-700': match.result === 'Empate'
              }"
            >
              {{ match.result }}
            </span>
            <div>
              <p class="text-sm font-semibold text-stone-800">vs. {{ match.opponent }}</p>
              <p class="text-xs text-stone-400">Modo: {{ match.type }} • {{ match.duration }}</p>
            </div>
          </div>

          <div class="text-right">
            <span class="text-xs font-mono text-stone-400">{{ match.date }}</span>
          </div>
        </div>
      </div>
    </div>

  </div>
</template>