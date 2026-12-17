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
    path: '/admin',
    name: 'admin-home',
    component: AdminHomeView,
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
    path: '/user',
    name: 'user-home',
    component: UserHomeView,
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

// Khi API được bảo vệ trả 401 (hết phiên hoặc bị khóa), xóa trạng thái xác thực và về /login.
setUnauthorizedHandler(() => {
  const { clearAuth } = useAuth()
  clearAuth()
  if (router.currentRoute.value.path !== '/login') {
    router.replace('/login')
  }
})

router.beforeEach(async (to) => {
  const { isAuthenticated, role, ensureSession } = useAuth()

  // Luôn kiểm tra phiên qua API me khi tải hoặc reload trang trước khi render route.
  await ensureSession()

  if (to.path === '/') {
    return isAuthenticated.value ? getHomePathByRole(role.value) : '/login'
  }

  if (to.meta.requiresAuth) {
    if (!isAuthenticated.value) {
      return '/login'
    }
    if (to.meta.role && to.meta.role !== role.value) {
      return { path: '/login', query: { reason: 'forbidden' } }
    }
  }

  if (to.meta.guestOnly && isAuthenticated.value && to.query.reason !== 'forbidden') {
    return getHomePathByRole(role.value)
  }

  return true
})

export default router
