<script setup>
import { ref, computed, onMounted } from "vue";
import axios from "axios";
import { useAuthStore } from "@/stores/auth";

const authStore = useAuthStore();

const depositForm = ref({ type: "MBWAY", reference: "", value: "" });
const withdrawForm = ref({ type: "MBWAY", reference: "", value: "" });

const activeTab = ref("deposit");
const isLoading = ref(false);
const errorMessage = ref("");
const successMessage = ref("");

// NOVO: histórico
const transactions = ref([]);
const loadingHistory = ref(false);

const referenceHints = {
  MBWAY: "915785345",
  PAYPAL: "john.doe@gmail.com",
  IBAN: "PT50123456781234567812349",
  MB: "45634-123456789",
  VISA: "4321567812345678",
};

const settings = ref({
  coins_per_euro: 10,
  platform_fee_percent: 10,
});

const depositHint = computed(() => referenceHints[depositForm.value.type] || "");
const withdrawHint = computed(() => referenceHints[withdrawForm.value.type] || "");

const FEE = computed(() => settings.value.platform_fee_percent);
const COINS_PER_EURO = computed(() => settings.value.coins_per_euro);

const parseValue = (raw) => {
  if (raw === "" || raw === null || raw === undefined) return 0;
  const n = Number(raw);
  if (!Number.isInteger(n) || n < 1 || n > 99) return 0;
  return n;
};

const depositValue = computed(() => parseValue(depositForm.value.value));
const withdrawValue = computed(() => parseValue(withdrawForm.value.value));

const depositPreview = computed(() => {
  const euros = depositValue.value;
  if (!euros) return { total: 0, fee: 0, net: 0 };
  const total = euros * COINS_PER_EURO.value;
  const fee = Math.round(total * (FEE.value / 100));
  return { total, fee, net: total - fee };
});

const withdrawPreview = computed(() => {
  const euros = withdrawValue.value;
  if (!euros) return { total: 0, fee: 0, needed: 0 };
  const total = euros * COINS_PER_EURO.value;
  const fee = Math.round(total * (FEE.value / 100));
  return { total, fee, needed: total + fee };
});

const balance = computed(() => authStore.user?.coins_balance ?? 0);
const maxWithdrawEuros = computed(() =>
  Math.floor(balance.value / (COINS_PER_EURO.value * (1 + FEE.value / 100)))
);

const canDeposit = computed(() => {
  return depositValue.value > 0 && depositForm.value.reference.trim() !== "";
});

const canWithdraw = computed(() => {
  if (withdrawValue.value <= 0) return false;
  if (withdrawForm.value.reference.trim() === "") return false;
  if (balance.value <= 0) return false;
  if (withdrawPreview.value.needed > balance.value) return false;
  return true;
});

const onValueInput = (form, event) => {
  let v = event.target.value.replace(/\D/g, "");
  if (v.length > 2) v = v.slice(0, 2);
  if (v.length > 1 && v.startsWith("0")) v = v.replace(/^0+/, "");
  form.value = v;
  event.target.value = v;
};

const extractError = (error) => {
  const data = error.response?.data;
  if (data?.errors) {
    const first = Object.values(data.errors)[0];
    return Array.isArray(first) ? first[0] : first;
  }
  if (data?.error) {
    const details = data.details?.message || data.details;
    return details ? `${data.error} (${details})` : data.error;
  }
  return "Erro ao contactar o servidor.";
};

const fetchTransactions = async () => {
  loadingHistory.value = true;
  try {
    const res = await axios.get(`${import.meta.env.VITE_API_URL}/api/wallet/transactions`);
    transactions.value = res.data;
  } catch (e) {
    console.error("Erro ao carregar histórico:", e);
  } finally {
    loadingHistory.value = false;
  }
};

const fetchSettings = async () => {
  try {
    const res = await axios.get(`${import.meta.env.VITE_API_URL}/api/settings`);
    settings.value = res.data;
  } catch (e) {
    console.error("Erro a carregar settings:", e);
  }
};

onMounted(() => {
  authStore.fetchUser();
  fetchSettings();
  fetchTransactions();
});

const submitDeposit = async () => {
  if (!canDeposit.value) return;
  errorMessage.value = "";
  successMessage.value = "";
  isLoading.value = true;
  try {
    const response = await axios.post(`${import.meta.env.VITE_API_URL}/api/wallet/deposit`, {
      type: depositForm.value.type,
      reference: depositForm.value.reference,
      value: depositValue.value,
    });
    successMessage.value = `Depósito efetuado! +${response.data.coins_added} moedas (taxa retida: ${response.data.fee_retained}).`;
    depositForm.value.reference = "";
    depositForm.value.value = "";
    await authStore.fetchUser();
    await fetchTransactions(); // <-- atualiza histórico
  } catch (error) {
    errorMessage.value = extractError(error);
  } finally {
    isLoading.value = false;
  }
};

const submitWithdraw = async () => {
  if (!canWithdraw.value) return;
  errorMessage.value = "";
  successMessage.value = "";
  isLoading.value = true;
  try {
    const response = await axios.post(`${import.meta.env.VITE_API_URL}/api/wallet/withdraw`, {
      type: withdrawForm.value.type,
      reference: withdrawForm.value.reference,
      value: withdrawValue.value,
    });
    successMessage.value = `Levantamento efetuado! -${response.data.coins_deducted} moedas.`;
    withdrawForm.value.reference = "";
    withdrawForm.value.value = "";
    await authStore.fetchUser();
    await fetchTransactions(); // <-- atualiza histórico
  } catch (error) {
    errorMessage.value = extractError(error);
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <div class="max-w-3xl mx-auto space-y-6">
    <h1 class="text-3xl font-bold text-amber-950">Carteira</h1>

    <!-- Saldo -->
    <div class="bg-amber-800 text-white p-6 rounded-xl shadow-lg">
      <p class="text-sm opacity-80">Saldo atual</p>
      <p class="text-4xl font-bold">
        {{ balance }} <span class="text-lg font-normal opacity-80">moedas</span>
      </p>
      <p class="text-xs opacity-60 mt-1">{{ COINS_PER_EURO }} moedas = 1€</p>
    </div>

    <!-- Abas -->
    <div class="flex gap-2 border-b">
      <button
        @click="activeTab = 'deposit'"
        :class="
          activeTab === 'deposit'
            ? 'border-amber-600 text-amber-900 font-bold'
            : 'text-slate-500'
        "
        class="px-4 py-2 border-b-2 transition-colors"
      >
        Depositar
      </button>
      <button
        @click="activeTab = 'withdraw'"
        :class="
          activeTab === 'withdraw'
            ? 'border-amber-600 text-amber-900 font-bold'
            : 'text-slate-500'
        "
        class="px-4 py-2 border-b-2 transition-colors"
      >
        Levantar
      </button>
    </div>

    <!-- Feedback -->
    <div
      v-if="errorMessage"
      class="bg-rose-100 border border-rose-400 text-rose-700 px-4 py-3 rounded-xl"
    >
      <strong>Ops! </strong>{{ errorMessage }}
    </div>
    <div
      v-if="successMessage"
      class="bg-emerald-100 border border-emerald-400 text-emerald-700 px-4 py-3 rounded-xl"
    >
      <strong>Sucesso! </strong>{{ successMessage }}
    </div>

    <!-- DEPÓSITO -->
    <div
      v-if="activeTab === 'deposit'"
      class="bg-white p-6 rounded-xl border shadow-sm space-y-4"
    >
      <h2 class="font-bold text-slate-800">Fazer um depósito</h2>
      <p class="text-xs text-slate-500">
        Deposita euros e recebe moedas. A plataforma retém {{FEE}}% de taxa.
      </p>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label class="text-xs font-semibold text-slate-700">Método</label>
          <select
            v-model="depositForm.type"
            class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm"
          >
            <option value="MBWAY">MBWAY</option>
            <option value="PAYPAL">PAYPAL</option>
            <option value="IBAN">IBAN</option>
            <option value="MB">MB (Multibanco)</option>
            <option value="VISA">VISA</option>
          </select>
        </div>
        <div>
          <label class="text-xs font-semibold text-slate-700">Valor (€)</label>
          <input
            :value="depositForm.value"
            @input="onValueInput(depositForm, $event)"
            type="text"
            inputmode="numeric"
            maxlength="2"
            placeholder="Ex: 4"
            class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm"
          />
        </div>
      </div>

      <div>
        <label class="text-xs font-semibold text-slate-700">Referência</label>
        <input
          v-model="depositForm.reference"
          type="text"
          :placeholder="depositHint"
          class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm font-mono"
        />
        <p class="text-xs text-slate-400 mt-1">
          <template v-if="depositForm.type === 'MBWAY'"
            >9 dígitos, começado por 9</template
          >
          <template v-else-if="depositForm.type === 'PAYPAL'">Email válido</template>
          <template v-else-if="depositForm.type === 'IBAN'"
            >2 letras + 23 dígitos</template
          >
          <template v-else-if="depositForm.type === 'MB'"
            >5 dígitos + hífen + 9 dígitos</template
          >
          <template v-else-if="depositForm.type === 'VISA'"
            >16 dígitos, começado por 4</template
          >
        </p>
      </div>

      <div
        v-if="depositPreview.total > 0"
        class="bg-slate-50 p-3 rounded-lg text-sm space-y-1"
      >
        <div class="flex justify-between">
          <span class="text-slate-500">Valor bruto:</span
          ><span class="font-mono">{{ depositPreview.total }} moedas</span>
        </div>
        <div class="flex justify-between text-slate-500">
          <span>Taxa ({{FEE}}%):</span><span class="font-mono">-{{ depositPreview.fee }}</span>
        </div>
        <div class="flex justify-between font-bold border-t pt-1">
          <span>Vais receber:</span
          ><span class="font-mono text-emerald-600">{{ depositPreview.net }} moedas</span>
        </div>
      </div>

      <button
        @click="submitDeposit"
        :disabled="isLoading || !canDeposit"
        class="w-full py-3 bg-amber-600 hover:bg-amber-500 text-white font-bold rounded-xl disabled:opacity-50"
      >
        {{ isLoading ? "A processar..." : "Depositar" }}
      </button>

      <p class="text-xs text-slate-500 text-center">
        Saldo atual: <strong class="font-mono">{{ balance }} moedas</strong>
      </p>
    </div>

    <!-- LEVANTAMENTO -->
    <div
      v-if="activeTab === 'withdraw'"
      class="bg-white p-6 rounded-xl border shadow-sm space-y-4"
    >
      <h2 class="font-bold text-slate-800">Fazer um levantamento</h2>
      <p class="text-xs text-slate-500">
        Levanta euros da tua conta. É cobrada uma taxa adicional de {{FEE}}%.
      </p>

      <div class="bg-slate-50 p-3 rounded-lg text-sm space-y-1">
        <div class="flex justify-between">
          <span class="text-slate-500">Saldo disponível:</span>
          <span class="font-mono font-bold">{{ balance }} moedas</span>
        </div>
        <div class="flex justify-between">
          <span class="text-slate-500">Máximo a levantar:</span>
          <span class="font-mono">{{ maxWithdrawEuros }} €</span>
        </div>
        <p v-if="balance <= 0" class="text-xs text-rose-600 mt-1">
          Não tens saldo suficiente para fazer um levantamento.
        </p>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label class="text-xs font-semibold text-slate-700">Método</label>
          <select
            v-model="withdrawForm.type"
            class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm"
          >
            <option value="MBWAY">MBWAY</option>
            <option value="PAYPAL">PAYPAL</option>
            <option value="IBAN">IBAN</option>
            <option value="MB">MB (Multibanco)</option>
            <option value="VISA">VISA</option>
          </select>
        </div>
        <div>
          <label class="text-xs font-semibold text-slate-700">Valor (€)</label>
          <input
            :value="withdrawForm.value"
            @input="onValueInput(withdrawForm, $event)"
            type="text"
            inputmode="numeric"
            maxlength="2"
            placeholder="Ex: 2"
            class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm"
          />
        </div>
      </div>

      <div>
        <label class="text-xs font-semibold text-slate-700">Referência</label>
        <input
          v-model="withdrawForm.reference"
          type="text"
          :placeholder="withdrawHint"
          class="w-full mt-1 px-3 py-2 bg-slate-50 border rounded-lg text-sm font-mono"
        />
      </div>

      <div
        v-if="withdrawPreview.total > 0"
        class="bg-slate-50 p-3 rounded-lg text-sm space-y-1"
      >
        <div class="flex justify-between">
          <span class="text-slate-500">Valor a receber:</span
          ><span class="font-mono">{{ withdrawPreview.total }} moedas</span>
        </div>
        <div class="flex justify-between text-slate-500">
          <span>Taxa ({{FEE}}%):</span
          ><span class="font-mono">+{{ withdrawPreview.fee }}</span>
        </div>
        <div class="flex justify-between font-bold border-t pt-1">
          <span>Total a deduzir:</span
          ><span class="font-mono text-rose-600"
            >{{ withdrawPreview.needed }} moedas</span
          >
        </div>
        <div v-if="withdrawPreview.needed > balance" class="text-xs text-rose-600 mt-1">
          ⚠️ Saldo insuficiente.
        </div>
      </div>

      <button
        @click="submitWithdraw"
        :disabled="isLoading || !canWithdraw"
        class="w-full py-3 bg-rose-600 hover:bg-rose-500 text-white font-bold rounded-xl disabled:opacity-50"
      >
        {{ isLoading ? "A processar..." : "Levantar" }}
      </button>

      <p class="text-xs text-slate-500 text-center">
        Saldo atual: <strong class="font-mono">{{ balance }} moedas</strong>
      </p>
    </div>

    <!-- NOVO: HISTÓRICO DE TRANSAÇÕES -->
    <div class="bg-white p-6 rounded-xl border shadow-sm space-y-3">
      <h2 class="font-bold text-slate-800">Histórico de transações</h2>

      <div v-if="loadingHistory" class="text-sm text-slate-500 text-center py-4">
        A carregar...
      </div>

      <div
        v-else-if="transactions.length === 0"
        class="text-sm text-slate-500 text-center py-4"
      >
        Ainda não tens transações.
      </div>

      <table class="w-full text-sm table-fixed">
        <thead class="text-xs text-slate-500 uppercase border-b">
          <tr>
            <th class="text-left py-2 pr-3 w-44 whitespace-nowrap">Data</th>
            <th class="text-left px-3 w-36 whitespace-nowrap">Tipo</th>
            <th class="text-right px-3 w-24 whitespace-nowrap">Moedas</th>
            <th class="text-right px-3 w-24 whitespace-nowrap">Euros</th>
            <th class="text-left px-3 w-28 whitespace-nowrap">Método</th>
            <th class="text-left pl-3 whitespace-nowrap">Referência</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="t in transactions" :key="t.id" class="border-t hover:bg-slate-50">
            <td class="py-2 pr-3 text-xs whitespace-nowrap">
              {{ new Date(t.datetime).toLocaleString("pt-PT") }}
            </td>
            <td class="px-3">
              <span
                :class="t.coins > 0 ? 'text-emerald-700' : 'text-rose-700'"
                class="text-xs font-semibold"
              >
                {{
                  t.type_name === "Coin purchase"
                    ? "Depósito"
                    : t.type_name === "Withdraw"
                    ? "Levantamento"
                    : t.type_name || "N/A"
                }}
              </span>
            </td>
            <td
              class="text-right px-3 font-mono font-bold"
              :class="t.coins > 0 ? 'text-emerald-600' : 'text-rose-600'"
            >
              {{ t.coins > 0 ? "+" : "" }}{{ t.coins }}
            </td>
            <td class="text-right px-3 font-mono text-xs">
              {{ t.euros !== null ? t.euros + "€" : "-" }}
            </td>
            <td class="text-xs px-3">{{ t.method ?? "-" }}</td>
            <td class="font-mono text-xs pl-3 truncate">{{ t.reference ?? "-" }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
