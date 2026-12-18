
<template>
  <div class="max-w-3xl mx-auto p-6 space-y-6">

    <div v-if="loading" class="text-center py-10">
      A carregar torneio...
    </div>

    <div v-else-if="error" class="bg-red-100 text-red-700 p-4 rounded">
      {{ error }}
    </div>

    <template v-else-if="tournament">

      <!-- Header -->
      <div class="bg-white rounded-xl shadow p-6 space-y-3">
        <h1 class="text-2xl font-bold">
          🏆 {{ tournament.name }}
        </h1>

        <div class="flex flex-wrap gap-2">
          <span class="bg-purple-100 text-purple-700 px-3 py-1 rounded-full text-sm">
            {{ tournament.entry_fee === 0 ? "Gratuito" : tournament.entry_fee + " moedas" }}
          </span>

          <span class="bg-blue-100 text-blue-700 px-3 py-1 rounded-full text-sm">
            {{ tournament.max_players }} jogadores
          </span>

          <span class="bg-green-100 text-green-700 px-3 py-1 rounded-full text-sm">
            {{ tournament.status || "Aberto" }}
          </span>
        </div>
      </div>

      <!-- Informações -->
      <div class="bg-white rounded-xl shadow p-6 space-y-4">
        <h2 class="text-lg font-bold">📊 Informações do torneio</h2>

        <div class="grid grid-cols-2 gap-4">
          <div class="bg-gray-50 p-4 rounded">
            <p class="text-sm text-gray-500">Taxa de inscrição</p>
            <p class="font-bold text-lg">{{ tournament.entry_fee }} moedas</p>
          </div>

          <div class="bg-gray-50 p-4 rounded">
            <p class="text-sm text-gray-500">Jogadores inscritos</p>
            <p class="font-bold text-lg">
              {{ players.length }} / {{ tournament.max_players }}
            </p>
          </div>

          <div class="bg-gray-50 p-4 rounded">
            <p class="text-sm text-gray-500">Vagas disponíveis</p>
            <p class="font-bold text-lg">{{ availableSlots }}</p>
          </div>

          <div class="bg-gray-50 p-4 rounded">
            <p class="text-sm text-gray-500">Estado</p>
            <p class="font-bold text-lg">{{ tournament.status }}</p>
          </div>
        </div>

        <!-- Ocupação -->
        <div>
          <div class="flex justify-between text-sm mb-1">
            <span>Ocupação do torneio</span>
            <span>{{ occupancy }}%</span>
          </div>

          <div class="w-full bg-gray-200 rounded-full h-3">
            <div
              class="bg-purple-600 h-3 rounded-full transition-all"
              :style="{ width: occupancy + '%' }"
            ></div>
          </div>
        </div>
      </div>

      <!-- Inscrição -->
      <div class="bg-white rounded-xl shadow p-6 space-y-3">
        <h2 class="text-lg font-bold">🎮 Participar no torneio</h2>

        <button
          v-if="canJoin"
          @click="joinTournament"
          :disabled="joining"
          class="w-full bg-purple-600 hover:bg-purple-700 text-white p-3 rounded font-bold disabled:opacity-50"
        >
          {{ joining ? "A inscrever..." : "Entrar no torneio" }}
        </button>

        <p v-else-if="isRegistered" class="text-green-600 font-semibold">
          ✓ Já estás inscrito neste torneio!
        </p>

        <p v-else-if="availableSlots <= 0" class="text-gray-500">
          Torneio cheio.
        </p>

        <p v-else class="text-gray-500">
          Inicia sessão com uma conta para participar.
        </p>
      </div>

      <!-- Jogadores -->
      <div class="bg-white rounded-xl shadow p-6 space-y-4">
        <h2 class="text-lg font-bold">👥 Jogadores inscritos</h2>

        <div v-if="players.length === 0" class="text-gray-500">
          Ainda não existem jogadores inscritos.
        </div>

        <div
          v-for="(player, index) in players"
          :key="player.id || index"
          class="flex items-center justify-between bg-gray-50 p-3 rounded"
        >
          <div class="flex items-center gap-3">
            <div class="bg-purple-100 text-purple-700 rounded-full w-9 h-9 flex items-center justify-center font-bold">
              {{ index + 1 }}
            </div>

            <span class="font-medium">
              {{ player.nickname || player.username || player.name || "Jogador" }}
            </span>
          </div>

          <span class="text-green-600 text-sm">Inscrito</span>
        </div>
      </div>

      <!-- Rondas -->
      <div class="bg-white rounded-xl shadow p-6 space-y-4">
        <h2 class="text-lg font-bold">⚔️ Rondas e jogos</h2>

        <div v-if="!tournament.rounds?.length" class="text-gray-500">
          As rondas ainda não foram geradas.
        </div>

        <div
          v-for="(round, index) in tournament.rounds || []"
          :key="round.id || index"
          class="border rounded-lg p-4 space-y-2"
        >
          <h3 class="font-bold">
            Ronda {{ round.number || index + 1 }}
          </h3>

          <div
            v-for="(match, matchIndex) in round.matches || []"
            :key="match.id || matchIndex"
            class="bg-gray-50 rounded p-3 flex justify-between items-center"
          >
            <span>
              {{ match.player1?.nickname || match.player1?.name || "Por definir" }}
              vs
              {{ match.player2?.nickname || match.player2?.name || "Por definir" }}
            </span>

            <span class="font-bold">
              {{ match.score || "A decorrer" }}
            </span>
          </div>
        </div>
      </div>

    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from "vue";
import axios from "axios";
import { useAuthStore } from "@/stores/auth";

const props = defineProps({
  id: {
    type: [String, Number],
    required: true
  }
});

const authStore = useAuthStore();

const tournament = ref(null);
const players = ref([]);

const loading = ref(true);
const joining = ref(false);
const error = ref("");

const API_URL = `${import.meta.env.VITE_API_URL}/api`;

const availableSlots = computed(() => {
  if (!tournament.value) return 0;

  return Math.max(
    0,
    tournament.value.max_players - players.value.length
  );
});

const occupancy = computed(() => {
  if (!tournament.value?.max_players) return 0;

  return Math.min(
    100,
    Math.round(
      (players.value.length / tournament.value.max_players) * 100
    )
  );
});

const isRegistered = computed(() => {
  const userId = authStore.user?.id;

  return !!userId && players.value.some(
    player => Number(player.id) === Number(userId)
  );
});

const canJoin = computed(() => {
  return (
    authStore.isLoggedIn &&
    !authStore.isGuest &&
    tournament.value?.status === "open" &&
    availableSlots.value > 0 &&
    !isRegistered.value
  );
});

// Carregar torneio
const fetchTournament = async () => {
  if (!props.id || props.id === "undefined") {
    error.value = "ID do torneio inválido. Verifica a navegação.";
    loading.value = false;
    return;
  }

  loading.value = true;
  error.value = "";

  try {
    console.log("A carregar torneio ID:", props.id);

    const response = await axios.get(
      `${API_URL}/tournaments/${encodeURIComponent(props.id)}`
    );

    tournament.value = response.data;
    players.value = response.data.players || [];

  } catch (err) {
    console.error("Erro ao carregar torneio:", err);

    error.value =
      err.response?.data?.message ||
      "Não foi possível carregar o torneio.";
  } finally {
    loading.value = false;
  }
};

// Inscrever
const joinTournament = async () => {
  if (!props.id || joining.value) return;

  if (!authStore.isLoggedIn || authStore.isGuest) {
    alert("Tens de iniciar sessão para participar.");
    return;
  }

  joining.value = true;

  try {
    const response = await axios.post(
      `${API_URL}/tournaments/${encodeURIComponent(props.id)}/join`
    );

    alert(response.data.message || "Inscrição realizada com sucesso!");

    await fetchTournament();

  } catch (err) {
    console.error("Erro na inscrição:", err);

    alert(
      err.response?.data?.message ||
      "Não foi possível entrar no torneio."
    );
  } finally {
    joining.value = false;
  }
};

onMounted(fetchTournament);

watch(() => props.id, fetchTournament);
</script>