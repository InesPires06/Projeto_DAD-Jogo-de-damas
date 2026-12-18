<script setup>
import { ref, watch } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useAuthStore } from "@/stores/auth";

const router = useRouter();
const route = useRoute();
const authStore = useAuthStore();

const credentials = ref({
  email: "",
  password: "",
});

const errorMessage = ref("");
const isLoading = ref(false);

watch(
  () => route.query,
  (query) => {
    if (query.banned === "1") {
      const cleanReason =
        typeof query.reason === "string"
          ? query.reason.trim().replace(/\.+$/, "")
          : "";
      errorMessage.value =
        cleanReason && cleanReason.toLowerCase() !== "sem motivo"
          ? `A tua conta foi banida. Motivo: ${cleanReason}. Se achares que foi um engano, contacta um administrador.`
          : "A tua conta foi banida. Se achares que foi um engano, contacta um administrador.";

      const { banned, reason: _reason, ...rest } = query;
      router.replace({ query: rest });
    }
  },
  { immediate: true }
);

const handleLogin = async () => {
  errorMessage.value = "";
  isLoading.value = true;

  try {
    await authStore.login(credentials.value);

    // NOVO: se houver ?redirect=..., volta para lá
    const redirect = route.query.redirect;
    if (redirect) {
      router.push(redirect);
    } else {
      router.push({ name: "lobby" });
    }
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      "Credenciais inválidas. Verifica o email e a palavra-passe.";
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <div
    class="max-w-md mx-auto my-12 bg-white p-8 rounded-2xl border border-amber-200/80 shadow-md space-y-6"
  >
    <div class="text-center space-y-2">
      <div
        class="w-12 h-12 rounded-full bg-amber-100 text-amber-900 flex items-center justify-center text-xl mx-auto border border-amber-300"
      >
        👑
      </div>
      <h1 class="text-2xl font-serif font-bold text-amber-950">Entrar no Clube</h1>
      <p class="text-xs text-stone-500">
        Insere as tuas credenciais para aceder à tua conta.
      </p>
    </div>

    <!-- Modal conta banida -->
    <Teleport to="body">
      <div
        v-if="errorMessage && errorMessage.includes('banida')"
        class="fixed inset-0 bg-black/60 flex items-center justify-center z-[100] p-4"
        @click.self="errorMessage = ''"
      >
        <div class="bg-white rounded-2xl p-6 max-w-sm w-full shadow-2xl space-y-4 text-center">
          <div
            class="w-12 h-12 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center text-2xl mx-auto"
          >
            🚫
          </div>
          <h3 class="text-lg font-bold text-slate-800">Conta banida</h3>
          <p class="text-sm text-slate-500">{{ errorMessage }}</p>
          <button
            @click="errorMessage = ''"
            class="w-full py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl"
          >
            Fechar
          </button>
        </div>
      </div>
    </Teleport>

    <!-- Erro normal (não-banido) -->
    <div
      v-if="errorMessage && !errorMessage.includes('banida')"
      class="p-3 bg-rose-50 border border-rose-200 text-rose-700 text-xs rounded-xl font-medium"
    >
      {{ errorMessage }}
    </div>

    <form @submit.prevent="handleLogin" class="space-y-4">
      <div class="space-y-1">
        <label class="text-xs font-semibold text-stone-700">Endereço de Email</label>
        <input
          v-model="credentials.email"
          type="email"
          required
          placeholder="admin@damas.pt"
          class="w-full px-4 py-2.5 text-sm bg-stone-50 border border-stone-300 rounded-xl focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600"
        />
      </div>

      <div class="space-y-1">
        <label class="text-xs font-semibold text-stone-700">Palavra-passe</label>
        <input
          v-model="credentials.password"
          type="password"
          required
          placeholder="••••••••"
          class="w-full px-4 py-2.5 text-sm bg-stone-50 border border-stone-300 rounded-xl focus:outline-none focus:border-amber-600 focus:ring-1 focus:ring-amber-600"
        />
      </div>

      <button
        type="submit"
        :disabled="isLoading"
        class="w-full py-3 bg-amber-800 hover:bg-amber-700 text-amber-50 font-bold text-sm rounded-xl transition-all shadow-md flex items-center justify-center space-x-2 disabled:opacity-50"
      >
        <span>{{ isLoading ? "A autenticar..." : "Entrar na Plataforma" }}</span>
      </button>
    </form>

    <div class="text-center pt-2 text-xs text-stone-500 border-t border-stone-100">
      Ainda não tens conta?
      <RouterLink to="/register" class="text-amber-800 font-bold hover:underline">
        Regista-te aqui
      </RouterLink>
    </div>
  </div>
</template>