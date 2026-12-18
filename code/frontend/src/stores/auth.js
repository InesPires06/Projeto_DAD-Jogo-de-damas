import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import axios from 'axios'
import { useSocketStore } from './socket'

export const useAuthStore = defineStore('auth', () => {
  const socketStore = useSocketStore()

  // 1. Vai buscar o token ao localStorage ao iniciar (para não perder no refresh)
  const token = ref(localStorage.getItem('auth_token') || null)
  const user = ref(JSON.parse(localStorage.getItem('auth_user')) || null)

  // Se já houver token guardado, configura o Axios global
  if (token.value) {
    axios.defaults.headers.common.Authorization = `Bearer ${token.value}`
  }

  const isLoggedIn = computed(() => token.value !== null)
  const isAdmin = computed(() => user.value?.type === 'A' || user.value?.role === 'Admin')
   const isGuest = computed(() => user.value?.is_guest === true)

  const displayName = computed(() => {
    return isLoggedIn.value ? user.value?.name || 'anonymous' : 'anonymous'
  })

  function clearSession() {
    token.value = null
    user.value = null
    localStorage.removeItem('auth_token')
    localStorage.removeItem('auth_user')
    delete axios.defaults.headers.common.Authorization
  }

  async function login(credentials) {
    // Usar o axios global
    const response = await axios.post(`${import.meta.env.VITE_API_URL}/api/login`, credentials)

    token.value = response.data.token
    user.value = response.data.user

    // Guardar no localStorage
    localStorage.setItem('auth_token', token.value)
    localStorage.setItem('auth_user', JSON.stringify(user.value))

    // Configurar o axios global
    axios.defaults.headers.common.Authorization = `Bearer ${token.value}`

    socketStore.login(user.value)
    return response
  }

  async function register(data) {
    const response = await axios.post(`${import.meta.env.VITE_API_URL}/api/register`, data);
    token.value = response.data.token;
    user.value = response.data.user;
    localStorage.setItem("auth_token", token.value);
    localStorage.setItem("auth_user", JSON.stringify(user.value));
    axios.defaults.headers.common.Authorization = `Bearer ${token.value}`;
    socketStore.login(user.value);
    return response;
  }

  async function guestLogin() {
    const response = await axios.post(`${import.meta.env.VITE_API_URL}/api/guest`)

    token.value = response.data.token
    user.value = response.data.user

    localStorage.setItem('auth_token', token.value)
    localStorage.setItem('auth_user', JSON.stringify(user.value))

    axios.defaults.headers.common.Authorization = `Bearer ${token.value}`

    socketStore.login(user.value)
    return response
  }

  async function logout() {
    try {
      await axios.post(`${import.meta.env.VITE_API_URL}/api/logout`)
    } catch (e) { }
    clearSession()
    socketStore.logout()
  }

  async function fetchUser() {
    const response = await axios.get(`${import.meta.env.VITE_API_URL}/api/users/me`)
    user.value = response.data
    localStorage.setItem('auth_user', JSON.stringify(user.value))
    return response
  }

  return {
    token,
    user,
    isLoggedIn,
    isAdmin,
    isGuest,
    displayName,
    login,
    guestLogin,
    register,
    logout,
    clearSession,
    fetchUser,
  }
})