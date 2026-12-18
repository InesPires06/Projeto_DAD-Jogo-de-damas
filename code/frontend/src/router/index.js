
import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

// Páginas
import LobbyPage from '@/pages/LobbyPage.vue'
import GamePage from '@/pages/GamePage.vue'
import ProfilePage from '@/pages/ProfilePage.vue'
import WalletPage from '@/pages/WalletPage.vue'
import RankingPage from '@/pages/RankingPage.vue'
import AdminDashboard from '@/pages/AdminDashboard.vue'
import CreateTournamentPage from '@/pages/CreateTournamentPage.vue'
import TournamentDetails from '@/pages/TournamentDetails.vue'

// Autenticação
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
      meta: { requiresAuth: true },
    },
    {
      path: '/wallet',
      name: 'wallet',
      component: WalletPage,
      meta: { requiresAuth: true },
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
      meta: {
        requiresAuth: true,
        requiresAdmin: true,
      },
    },

    // Criar torneio (apenas administrador)
    {
      path: '/tournaments/create',
      name: 'create-tournament',
      component: CreateTournamentPage,
      meta: {
        requiresAuth: true,
        requiresAdmin: true,
      },
    },

    // Detalhes do torneio
    {
      path: '/tournaments/:id',
      name: 'tournament-details',
      component: TournamentDetails,
      props: true,
    },
  ],
})

// Proteção das rotas
router.beforeEach((to, from, next) => {
  const authStore = useAuthStore()

  if (to.meta.requiresAuth && !authStore.isLoggedIn) {
    return next({
      name: 'login',
      query: { redirect: to.fullPath },
    })
  }

  if (to.meta.requiresAdmin && !authStore.isAdmin) {
    return next({ name: 'lobby' })
  }

  next()
})

export default router