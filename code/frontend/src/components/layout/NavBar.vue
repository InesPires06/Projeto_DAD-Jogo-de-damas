<script setup>
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";

const router = useRouter();
const authStore = useAuthStore();

const handleLogout = async () => {
  await authStore.logout();
  router.push({ name: "login" });
};
</script>

<template>
  <header class="bg-amber-950 text-amber-100 border-b border-amber-800 shadow-lg">
    <div class="max-w-5xl mx-auto px-4 py-3 flex items-center justify-between">
      <!-- Logo / Título do Clube -->
      <RouterLink
        to="/lobby"
        class="flex items-center space-x-2 font-serif font-bold text-lg text-amber-200 hover:text-white transition-colors"
      >
        <span class="text-xl">👑</span>
        <span>Clube de Damas</span>
      </RouterLink>

      <!-- Navegação Principal -->
      <nav class="flex items-center space-x-6 text-sm font-medium">
        <RouterLink to="/lobby" class="hover:text-amber-300 transition-colors">
          Lobby
        </RouterLink>

        <RouterLink to="/ranking" class="hover:text-amber-300 transition-colors">
          Ranking
        </RouterLink>

        <!-- Links para Utilizadores Autenticados -->
        <template v-if="authStore.isLoggedIn">
          <!-- Carteira: EXCLUSIVO a contas reais (guests não têm carteira) -->
          <RouterLink
            v-if="!authStore.isGuest"
            to="/wallet"
            class="hover:text-amber-300 transition-colors flex items-center space-x-1"
          >
            <span>Carteira</span>
          </RouterLink>

          <!-- Perfil: qualquer user logado (inclui guest — o perfil adapta-se) -->
          <RouterLink to="/profile" class="hover:text-amber-300 transition-colors">
            Perfil
          </RouterLink>

          <!-- Link EXCLUSIVO para Administradores -->
          <RouterLink
            v-if="authStore.isAdmin"
            to="/admin"
            class="px-3 py-1 rounded-lg bg-amber-800 text-amber-200 hover:bg-amber-700 font-semibold border border-amber-600 transition-colors"
          >
            🛡️ Administração
          </RouterLink>
        </template>
      </nav>

      <!-- Botões de Sessão (Login / Registar / Logout) -->
      <div class="flex items-center space-x-3 text-xs">
        <template v-if="authStore.isLoggedIn">
          <!-- Badge "Convidado" para guests -->
          <span
            v-if="authStore.isGuest"
            class="px-2 py-0.5 rounded-full bg-amber-800/60 text-amber-200 border border-amber-700/60 text-[10px] font-bold uppercase tracking-wider hidden sm:inline"
            title="Sessão temporária — cria conta para guardar o teu progresso"
          >
            Convidado
          </span>

          <span v-else class="text-amber-300/80 font-mono hidden sm:inline">
            {{ authStore.user?.name || "Jogador" }}
          </span>

          <button
            @click="handleLogout"
            class="px-3 py-1.5 rounded-xl bg-amber-900/80 hover:bg-rose-900 text-amber-200 hover:text-white border border-amber-700/60 transition-colors font-semibold"
          >
            Sair
          </button>
        </template>

        <template v-else>
          <RouterLink
            to="/login"
            class="px-3.5 py-1.5 rounded-xl bg-amber-900 hover:bg-amber-800 text-amber-200 border border-amber-700 transition-colors font-semibold"
          >
            Entrar
          </RouterLink>
          <RouterLink
            to="/register"
            class="px-3.5 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-500 text-amber-950 font-bold transition-all shadow-sm"
          >
            Registar
          </RouterLink>
        </template>
      </div>
    </div>
  </header>
</template>
