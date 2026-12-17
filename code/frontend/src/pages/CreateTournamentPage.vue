<template>
  <div class="max-w-md mx-auto p-6 bg-white rounded-xl shadow space-y-4">
    <h1 class="text-xl font-bold">🏆 Criar Torneio</h1>

    <div>
      <label class="block text-sm font-medium mb-1">
        Nome do torneio
      </label>
      <input
        v-model="name"
        placeholder="Ex: Torneio de Damas"
        class="w-full border p-2 rounded"
      />
    </div>

    <div>
      <label class="block text-sm font-medium mb-1">
        Taxa de inscrição
      </label>

      <select
        v-model.number="entryFee"
        class="w-full border p-2 rounded"
      >
        <option :value="0">Gratuito (0 €)</option>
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
        class="w-full border p-2 rounded"
      >
        <option :value="4">4 jogadores</option>
        <option :value="8">8 jogadores</option>
        <option :value="16">16 jogadores</option>
      </select>
    </div>

    <button
      @click="createTournament"
      :disabled="loading || !name.trim()"
      class="w-full bg-purple-600 hover:bg-purple-700 text-white p-2 rounded disabled:opacity-50"
    >
      {{ loading ? "A criar..." : "Criar Torneio" }}
    </button>
  </div>
</template>

<script setup>
import { ref } from "vue";
import axios from "axios";

const name = ref("");
const entryFee = ref(0);
const maxPlayers = ref(8);
const loading = ref(false);

const createTournament = async () => {
  if (!name.value.trim()) {
    alert("Introduz o nome do torneio.");
    return;
  }

  loading.value = true;

  try {
    await axios.post(
      `${import.meta.env.VITE_API_URL}/api/tournaments`,
      {
        name: name.value,
        entry_fee: entryFee.value,
        max_players: maxPlayers.value,
      }
    );

    alert("Torneio criado com sucesso!");

    name.value = "";
    entryFee.value = 0;
    maxPlayers.value = 8;

  } catch (error) {
    alert(error.response?.data?.message || "Erro ao criar torneio.");
  } finally {
    loading.value = false;
  }
};
</script>