<script setup>
import { ref, computed } from 'vue'

// 1. Estatísticas Globais da Plataforma (Simuladas/Exigidas no Enunciado)
const platformStats = ref({
  totalUsers: 5, // Bate certo com os 5 utilizadores reais da tua BD!
  activeGames: 2,
  totalCoinsInCirculation: 1250,
  platformRevenue: 125 // Taxa retenção do clube (10%)
})

// 2. Lista de Utilizadores (Refletindo a BD com suporte a filtro)
const users = ref([
  { id: 1, name: 'Administrador Principal', email: 'admin@damas.pt', role: 'Admin', status: 'Ativo', joined: '10 Nov 2026' },
  { id: 2, name: 'Maria Silva', email: 'maria.silva@exemplo.pt', role: 'Jogador', status: 'Ativo', joined: '15 Nov 2026' },
  { id: 3, name: 'João Santos', email: 'joao.santos@exemplo.pt', role: 'Jogador', status: 'Ativo', joined: '18 Nov 2026' },
  { id: 4, name: 'Rui Oliveira', email: 'rui.oliveira@exemplo.pt', role: 'Jogador', status: 'Bloqueado', joined: '20 Nov 2026' },
  { id: 5, name: 'Ana Costa', email: 'ana.costa@exemplo.pt', role: 'Jogador', status: 'Ativo', joined: '22 Nov 2026' }
])

const searchQuery = ref('')

// Filtro simples de pesquisa por nome ou email
const filteredUsers = computed(() => {
  if (!searchQuery.value) return users.value
  const query = searchQuery.value.toLowerCase()
  return users.value.filter(u => 
    u.name.toLowerCase().includes(query) || 
    u.email.toLowerCase().includes(query)
  )
})

// Função para Alternar Estado do Utilizador (Bloquear / Desbloquear)
const toggleUserStatus = (user) => {
  if (user.role === 'Admin') {
    alert('Não é possível bloquear a conta de um Administrador.')
    return
  }
  
  user.status = user.status === 'Ativo' ? 'Bloqueado' : 'Ativo'
}
</script>

<template>
  <div class="max-w-5xl mx-auto space-y-8">
    
    <!-- Cabeçalho Principal -->
    <div class="border-b border-amber-200/80 pb-4">
      <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-amber-900 text-amber-100 text-xs font-semibold mb-2">
        <span>🛡️ Área Restrita de Administração</span>
      </div>
      <h1 class="text-3xl font-serif font-bold text-amber-950">Painel de Controlo da Plataforma</h1>
      <p class="text-sm text-stone-600 mt-1">
        Gestão de contas de utilizadores, métricas globais e supervisão do clube.
      </p>
    </div>

    <!-- PAINEL 1: Métricas Globais da Plataforma -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
      <div class="bg-white p-4 rounded-2xl border border-amber-200/80 shadow-sm">
        <span class="text-xs font-semibold text-stone-500 uppercase">Utilizadores</span>
        <p class="text-2xl font-serif font-bold text-amber-950 mt-1">{{ platformStats.totalUsers }}</p>
      </div>

      <div class="bg-white p-4 rounded-2xl border border-amber-200/80 shadow-sm">
        <span class="text-xs font-semibold text-stone-500 uppercase">Partidas Ativas</span>
        <p class="text-2xl font-serif font-bold text-emerald-700 mt-1">{{ platformStats.activeGames }}</p>
      </div>

      <div class="bg-white p-4 rounded-2xl border border-amber-200/80 shadow-sm">
        <span class="text-xs font-semibold text-stone-500 uppercase">Moedas em Trânsito</span>
        <p class="text-2xl font-serif font-bold text-amber-800 mt-1">{{ platformStats.totalCoinsInCirculation }} 🪙</p>
      </div>

      <div class="bg-white p-4 rounded-2xl border border-amber-200/80 shadow-sm">
        <span class="text-xs font-semibold text-stone-500 uppercase">Receita de Taxas (10%)</span>
        <p class="text-2xl font-serif font-bold text-amber-900 mt-1">{{ platformStats.platformRevenue }} 🪙</p>
      </div>
    </div>

    <!-- PAINEL 2: Tabela de Gestão de Utilizadores -->
    <div class="bg-white rounded-2xl border border-amber-200/80 shadow-sm overflow-hidden space-y-4 p-6">
      
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-stone-100 pb-4">
        <div>
          <h2 class="text-lg font-serif font-bold text-amber-950">Gestão de Contas de Jogadores</h2>
          <p class="text-xs text-stone-500">Lista completa de utilizadores registados na plataforma</p>
        </div>

        <!-- Campo de Pesquisa -->
        <div class="w-full sm:w-64">
          <input 
            v-model="searchQuery"
            type="text" 
            placeholder="Pesquisar por nome ou email..."
            class="w-full px-3 py-2 text-xs bg-stone-50 border border-stone-300 rounded-xl focus:outline-none focus:border-amber-600"
          />
        </div>
      </div>

      <!-- Tabela de Jogadores -->
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-stone-700">
          <thead class="bg-stone-50 text-xs uppercase tracking-wider text-amber-900 font-semibold border-b border-stone-200">
            <tr>
              <th class="px-4 py-3">Utilizador</th>
              <th class="px-4 py-3">Papel</th>
              <th class="px-4 py-3">Estado</th>
              <th class="px-4 py-3">Data de Registo</th>
              <th class="px-4 py-3 text-right">Ação</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-stone-100">
            <tr v-for="u in filteredUsers" :key="u.id" class="hover:bg-amber-50/20 transition-colors">
              <td class="px-4 py-3.5">
                <p class="font-semibold text-stone-900">{{ u.name }}</p>
                <p class="text-xs text-stone-400">{{ u.email }}</p>
              </td>
              <td class="px-4 py-3.5">
                <span 
                  class="px-2 py-0.5 rounded text-xs font-bold"
                  :class="u.role === 'Admin' ? 'bg-amber-100 text-amber-900 border border-amber-300' : 'bg-stone-100 text-stone-700'"
                >
                  {{ u.role }}
                </span>
              </td>
              <td class="px-4 py-3.5">
                <span 
                  class="px-2.5 py-0.5 rounded-full text-xs font-semibold"
                  :class="u.status === 'Ativo' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'"
                >
                  {{ u.status }}
                </span>
              </td>
              <td class="px-4 py-3.5 font-mono text-xs text-stone-500">{{ u.joined }}</td>
              <td class="px-4 py-3.5 text-right">
                <button 
                  v-if="u.role !== 'Admin'"
                  @click="toggleUserStatus(u)"
                  class="px-3 py-1 rounded-lg text-xs font-bold transition-colors"
                  :class="u.status === 'Ativo' 
                    ? 'bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200' 
                    : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200'"
                >
                  {{ u.status === 'Ativo' ? 'Bloquear' : 'Desbloquear' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

    </div>

  </div>
</template>