<template>
  <div class="max-w-md mx-auto p-6 bg-white rounded-xl shadow space-y-5">
    <h1 class="text-2xl font-bold text-slate-800">
      🏆 Criar Torneio
    </h1>

    <div v-if="error" class="bg-red-100 text-red-700 p-3 rounded-lg">
      {{ error }}
    </div>

    <div v-if="success" class="bg-green-100 text-green-700 p-3 rounded-lg">
      {{ success }}
    </div>

    <div>
      <label class="block text-sm font-medium mb-1">
        Nome do torneio
      </label>
      <input
        v-model="name"
        type="text"
        maxlength="255"
        placeholder="Ex: Torneio de Damas"
        class="w-full border p-3 rounded-lg"
      />
    </div>

    <div>
      <label class="block text-sm font-medium mb-1">
        Taxa de inscrição
      </label>
      <select
        v-model.number="entryFee"
        class="w-full border p-3 rounded-lg"
      >
        <option :value="0">Gratuito (0 moedas)</option>
        <option :value="10">10 moedas (1 €)</option>
        <option :value="20">20 moedas (2 €)</option>
        <option :value="50">50 moedas (5 €)</option>
        <option :value="100">100 moedas (10 €)</option>
      </select>
    </div>

    <div>
      <label class="block text-sm font-medium mb-1">
        Número máximo de jogadores
      </label>
      <select
        v-model.number="maxPlayers"
        class="w-full border p-3 rounded-lg"
      >
        <option :value="4">4 jogadores</option>
        <option :value="8">8 jogadores</option>
        <option :value="16">16 jogadores</option>
      </select>
    </div>

    <div class="bg-purple-50 p-4 rounded-lg space-y-2">
      <h2 class="font-bold text-purple-800">Resumo</h2>
      <p class="text-sm">Jogadores: {{ maxPlayers }}</p>
      <p class="text-sm">Inscrição: {{ entryFee }} moedas</p>
      <p class="text-sm">
        Total potencial de inscrições:
        <strong>{{ entryFee * maxPlayers }} moedas</strong>
      </p>
    </div>

    <button
      @click="createTournament"
      :disabled="loading || !name.trim()"
      class="w-full bg-purple-600 hover:bg-purple-700 text-white p-3 rounded-lg font-bold disabled:opacity-50"
    >
      {{ loading ? "A criar..." : "🏆 Criar Torneio" }}
    </button>

    <button
      @click="router.push('/lobby')"
      class="w-full bg-slate-200 hover:bg-slate-300 p-3 rounded-lg"
    >
      Voltar
    </button>
  </div>
</template>

<script setup>
import { ref } from "vue";
import { useRouter } from "vue-router";
import axios from "axios";

const router = useRouter();

const name = ref("");
const entryFee = ref(0);
const maxPlayers = ref(8);

const loading = ref(false);
const error = ref("");
const success = ref("");

const API_URL = `${import.meta.env.VITE_API_URL}/api`;

const createTournament = async () => {
  if (!name.value.trim()) {
    error.value = "Introduz o nome do torneio.";
    return;
  }

  loading.value = true;
  error.value = "";
  success.value = "";

  try {
    const response = await axios.post(
      `${API_URL}/tournaments`,
      {
        name: name.value.trim(),
        entry_fee: entryFee.value,
        max_players: maxPlayers.value,
      }
    );

    success.value = "Torneio criado com sucesso!";

    const tournamentId = response.data.tournament.id;

    setTimeout(() => {
      router.push(`/tournaments/${tournamentId}`);
    }, 1000);

  } catch (err) {
    error.value =
      err.response?.data?.message ||
      "Erro ao criar torneio.";

    if (err.response?.status === 422) {
      error.value = Object.values(
        err.response.data.errors || {}
      ).flat().join(" ");
    }
  } finally {
    loading.value = false;
  }
};
</script>