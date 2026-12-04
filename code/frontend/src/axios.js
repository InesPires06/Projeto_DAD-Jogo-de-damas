import axios from 'axios'

// Endereço base da API Laravel (ajusta a porta se o teu backend rodar noutra porta, ex: 8000)
const api = axios.create({
  baseURL: 'http://localhost:8000/api',
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  }
})


// Injeta o Token JWT/Sanctum em todos os pedidos se ele existir no localStorage
api.interceptors.request.use((config) => {
  const token = localStorage.getItem('token')
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

export default api
