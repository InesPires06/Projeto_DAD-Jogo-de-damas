<script setup>
import { ref } from 'vue'

// Dados simulados do perfil do jogador
const user = ref({
  name: 'Maria Silva',
  username: 'mariasilva_pt',
  email: 'maria.silva@exemplo.pt',
  rating: 1250,
  joinedDate: 'Novembro 2026',
  stats: {
    played: 24,
    wins: 16,
    losses: 6,
    draws: 2
  }
})

// Histórico de partidas recentes
const matchHistory = ref([
  { id: 104, opponent: 'João Santos', result: 'Vitória', type: 'Competitivo', date: '03 Dez 2026', duration: '12m' },
  { id: 98, opponent: 'Rui Oliveira', result: 'Derrota', type: 'Competitivo', date: '01 Dez 2026', duration: '18m' },
  { id: 85, opponent: 'Ana Costa', result: 'Vitória', type: 'Casual', date: '28 Nov 2026', duration: '08m' },
  { id: 72, opponent: 'Pedro Alves', result: 'Empate', type: 'Competitivo', date: '25 Nov 2026', duration: '25m' }
])

const isEditing = ref(false)
const editForm = ref({ ...user.value })

const saveProfile = () => {
  user.value.name = editForm.value.name
  user.value.email = editForm.value.email
  isEditing.value = false
  alert('Perfil atualizado com sucesso!')
}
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
        @click="isEditing = !isEditing"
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
            {{ user.name.charAt(0) }}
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
            <span>{{ Math.round((user.stats.wins / user.stats.played) * 100) }}%</span>
          </div>
          <div class="w-full h-2.5 bg-stone-100 rounded-full overflow-hidden border border-stone-200">
            <div 
              class="h-full bg-emerald-600 rounded-full" 
              :style="{ width: `${(user.stats.wins / user.stats.played) * 100}%` }"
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