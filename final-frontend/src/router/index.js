
import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { setUnauthorizedHandler } from '@/services/api'
import LoginView from '@/views/LoginView.vue'
import AdminHomeView from '@/views/AdminHomeView.vue'
import UserHomeView from '@/views/UserHomeView.vue'

const routes = [
  {
    path: '/',
    name: 'root',
    redirect: '/login',
  },
  {
    path: '/login',
    name: 'login',
    component: LoginView,
    meta: { guestOnly: true },
  },
  {
    path: '/forgot-password',
    name: 'forgot-password',
    component: () => import('@/views/ForgotPasswordView.vue'),
  },
  {
    path: '/register',
    name: 'register',
    component: () => import('@/views/RegisterView.vue'),
    meta: { guestOnly: true },
  },
  {
    path: '/activate',
    name: 'activate',
    component: () => import('@/views/ActivateView.vue'),
  },
  {
    path: '/admin',
    name: 'admin-home',
    component: AdminHomeView,
    meta: { requiresAuth: true, role: 'admin' },
  },
  {
    path: '/admin/users',
    name: 'users-search',
    component: () => import('@/views/UserManagementView.vue'),
    meta: { requiresAuth: true, role: 'admin' },
  },
  {
    path: '/admin/classrooms',
    name: 'classrooms-search',
    component: () => import('@/views/ClassroomListView.vue'),
    meta: { requiresAuth: true, role: 'admin' },
  },
  {
    path: '/admin/classrooms/create',
    name: 'classrooms-create',
    component: () => import('@/views/ClassroomCreateView.vue'),
    meta: { requiresAuth: true, role: 'admin' },
  },
  {
    path: '/admin/device-types',
    name: 'device-types-search',
    component: () => import('@/views/DeviceTypeListView.vue'),
    meta: { requiresAuth: true, role: 'admin' },
  },
  {
    path: '/user',
    name: 'user-home',
    component: UserHomeView,
    meta: { requiresAuth: true, role: 'user' },
  },
  {
    path: '/user/profile',
    name: 'user-profile',
    component: UserHomeView,
    props: { profilePending: true },
    meta: { requiresAuth: true, role: 'user' },
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

function getHomePathByRole(role) {
  if (role === 'admin') {
    return '/admin'
  }

  if (role === 'user') {
    return '/user'
  }

  return '/login'
}

// Handle unauthorized API responses.
setUnauthorizedHandler(() => {
  const { clearAuth } = useAuth()

  clearAuth()

  if (router.currentRoute.value.path !== '/login') {
    router.replace('/login')
  }
})

// Check authentication before entering protected routes.
router.beforeEach(async (to) => {
  const { isAuthenticated, role, ensureSession } = useAuth()

  await ensureSession()

  if (to.path === '/') {
    return isAuthenticated.value
      ? getHomePathByRole(role.value)
      : '/login'
  }

  if (to.meta.requiresAuth) {
    if (!isAuthenticated.value) {
      return '/login'
    }

    if (to.meta.role && to.meta.role !== role.value) {
      return {
        path: '/login',
        query: { reason: 'forbidden' },
      }
    }
  }

  if (
    to.meta.guestOnly &&
    isAuthenticated.value &&
    to.query.reason !== 'forbidden'
  ) {
    if (to.name === 'register' && role.value === 'user') {
      return { name: 'user-profile' }
    }
    return getHomePathByRole(role.value)
  }

  return true
})

export default router
