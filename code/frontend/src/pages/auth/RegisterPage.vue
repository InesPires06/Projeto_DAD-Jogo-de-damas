<script setup>
import { ref, computed } from "vue";
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";

const router = useRouter();
const authStore = useAuthStore();

const form = ref({
  name: "",
  email: "",
  nickname: "",
  password: "",
  password_confirmation: "",
});

const errorMessage = ref("");
const isLoading = ref(false);

const passwordRules = computed(() => ({
  minLength: form.value.password.length >= 8,
  hasUpper: /[A-Z]/.test(form.value.password),
  hasLower: /[a-z]/.test(form.value.password),
  hasNumber: /\d/.test(form.value.password),
  hasSymbol: /[^A-Za-z0-9]/.test(form.value.password),
  matches:
    form.value.password !== "" &&
    form.value.password === form.value.password_confirmation,
}));

const isPasswordValid = computed(() => Object.values(passwordRules.value).every(Boolean));

const handleRegister = async () => {
  errorMessage.value = "";

  if (!isPasswordValid.value) {
    errorMessage.value = "A palavra-passe não cumpre todos os requisitos de segurança.";
    return;
  }
  if (form.value.password !== form.value.password_confirmation) {
    errorMessage.value = "As palavras-passe não coincidem.";
    return;
  }

  isLoading.value = true;
  try {
    await authStore.register(form.value);
    router.push({ name: "lobby" }); // auto-login → vai direto ao lobby
  } catch (error) {
    const data = error.response?.data;

    // Erros de validação do Laravel (422): { errors: { campo: [...] } }
    if (data?.errors) {
      const first = Object.values(data.errors)[0];
      errorMessage.value = Array.isArray(first) ? first[0] : first;
    } else if (data?.message) {
      errorMessage.value = data.message;
    } else {
      errorMessage.value = "Erro ao criar conta. Tenta novamente.";
    }
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <div class="max-w-md mx-auto my-8 bg-white p-8 rounded-xl border shadow-sm space-y-6">
    <div class="space-y-2 text-center">
      <h1 class="text-2xl font-bold tracking-tight text-slate-800">
        Criar Conta de Jogador
      </h1>
      <p class="text-sm text-slate-500">
        Regista-te para jogares partidas competitivas e gerires a tua carteira.
      </p>
    </div>

    <!-- Aviso de erro -->
    <div
      v-if="errorMessage"
      class="p-3 bg-rose-50 border border-rose-200 text-rose-700 text-xs rounded-xl font-medium"
    >
      {{ errorMessage }}
    </div>

    <form @submit.prevent="handleRegister" class="space-y-4">
      <div class="space-y-1">
        <label class="text-xs font-semibold text-slate-700">Nome</label>
        <input
          v-model="form.name"
          type="text"
          required
          placeholder="Ex: Maria Silva"
          class="w-full px-3 py-2 text-sm border rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        />
      </div>

      <div class="space-y-1">
        <label class="text-xs font-semibold text-slate-700">Nickname</label>
        <input
          v-model="form.nickname"
          type="text"
          required
          maxlength="20"
          placeholder="Ex: mariasilva"
          class="w-full px-3 py-2 text-sm border rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        />
        <p class="text-xs text-slate-400">
          Até 20 caracteres · usado no ranking e no jogo
        </p>
      </div>

      <div class="space-y-1">
        <label class="text-xs font-semibold text-slate-700">Endereço de Email</label>
        <input
          v-model="form.email"
          type="email"
          required
          placeholder="exemplo@email.com"
          class="w-full px-3 py-2 text-sm border rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        />
      </div>

      <div class="space-y-1">
        <label class="text-xs font-semibold text-slate-700">Palavra-passe</label>
        <input
          v-model="form.password"
          type="password"
          required
          minlength="8"
          placeholder="Mínimo 8 caracteres"
          class="w-full px-3 py-2 text-sm border rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        />
        <ul class="mt-2 space-y-1 text-xs">
          <li :class="passwordRules.minLength ? 'text-emerald-600' : 'text-slate-400'">
            {{ passwordRules.minLength ? "✓" : "•" }} Mínimo 8 caracteres
          </li>
          <li :class="passwordRules.hasUpper ? 'text-emerald-600' : 'text-slate-400'">
            {{ passwordRules.hasUpper ? "✓" : "•" }} Pelo menos uma maiúscula
          </li>
          <li :class="passwordRules.hasLower ? 'text-emerald-600' : 'text-slate-400'">
            {{ passwordRules.hasLower ? "✓" : "•" }} Pelo menos uma minúscula
          </li>
          <li :class="passwordRules.hasNumber ? 'text-emerald-600' : 'text-slate-400'">
            {{ passwordRules.hasNumber ? "✓" : "•" }} Pelo menos um número
          </li>
          <li :class="passwordRules.hasSymbol ? 'text-emerald-600' : 'text-slate-400'">
            {{ passwordRules.hasSymbol ? "✓" : "•" }} Pelo menos um símbolo (!@#$%...)
          </li>
          <li :class="passwordRules.matches ? 'text-emerald-600' : 'text-slate-400'">
            {{ passwordRules.matches ? "✓" : "•" }} As palavras-passe coincidem
          </li>
        </ul>
      </div>

      <div class="space-y-1">
        <label class="text-xs font-semibold text-slate-700"
          >Confirmar Palavra-passe</label
        >
        <input
          v-model="form.password_confirmation"
          type="password"
          required
          placeholder="Repete a palavra-passe"
          class="w-full px-3 py-2 text-sm border rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        />
      </div>

      <button
        type="submit"
        :disabled="isLoading || !isPasswordValid"
        class="w-full py-2.5 bg-amber-600 hover:bg-amber-500 text-white font-semibold text-sm rounded-lg shadow transition-colors disabled:opacity-50"
      >
        {{ isLoading ? "A criar conta..." : "Registar Conta" }}
      </button>
    </form>

    <div class="text-center text-xs text-slate-500 pt-4 border-t">
      Já tens conta?
      <RouterLink to="/login" class="text-amber-600 font-semibold hover:underline">
        Entrar na conta
      </RouterLink>
    </div>
  </div>
</template>