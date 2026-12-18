import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
// Páginas criadas em src/pages/
import LobbyPage from '@/pages/LobbyPage.vue'
import GamePage from '@/pages/GamePage.vue'
import ProfilePage from '@/pages/ProfilePage.vue'
import WalletPage from '@/pages/WalletPage.vue'
import RankingPage from '@/pages/RankingPage.vue'
import AdminDashboard from '@/pages/AdminDashboard.vue'
import CreateTournamentPage from "@/pages/CreateTournamentPage.vue";
import TournamentDetails from '@/pages/TournamentDetails.vue';

// Páginas criadas em src/pages/auth/
import LoginPage from '@/pages/auth/LoginPage.vue'
import RegisterPage from '@/pages/auth/RegisterPage.vue'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      redirect: '/lobby',
    },
    {
      path: '/lobby',
      name: 'lobby',
      component: LobbyPage,
    },
    {
      path: '/login',
      name: 'login',
      component: LoginPage,
    },
    {
      path: '/register',
      name: 'register',
      component: RegisterPage,
    },
    {
      path: '/game/:id',
      name: 'game',
      component: GamePage,
      props: true,
    },
    {
      path: '/profile',
      name: 'profile',
      component: ProfilePage,
      meta: { requiresAuth: true }, // Requer Login
    },
    {
      path: '/wallet',
      name: 'wallet',
      component: WalletPage,
      meta: { requiresAuth: true }, // Requer Login
    },
    {
      path: '/ranking',
      name: 'ranking',
      component: RankingPage,
    },
    {
      path: '/admin',
      name: 'admin',
      component: AdminDashboard,
      meta: { requiresAuth: true, requiresAdmin: true }, // Requer Admin
    },
    {
      path: "/tournaments/create",
      name: "create-tournament",
      component: CreateTournamentPage
    },
    {
      path: '/tournaments/:id',
      name: 'tournament-details',
      component: TournamentDetails,
      props: true,
    },
  ],
})

// Guarda Global de Navegação (Proteção contra acessos não autorizados)
router.beforeEach((to, from, next) => {
  const authStore = useAuthStore()

  // 1\. Se a rota exigir autenticação e o utilizador não estiver ligado -> Vai para o Login
  if (to.meta.requiresAuth && !authStore.isLoggedIn) {
    return next({ name: 'login' })
  }
  // 2\. Se a rota exigir permissão de Admin e o utilizador não for Admin -&gt; Envia para o Lobby
  if (to.meta.requiresAdmin && !authStore.isAdmin) {
    return next({ name: 'lobby' })
  }
  next()
})
export default router
