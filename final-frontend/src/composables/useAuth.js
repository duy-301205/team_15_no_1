import { computed, ref } from 'vue'
import authService from '@/services/authService'

const user = ref(null)
const sessionChecked = ref(false)
const isCheckingSession = ref(false)

let pendingSessionPromise = null

/**
 * Composable quản lý trạng thái xác thực phía Frontend.
 * Trạng thái chỉ lưu trong bộ nhớ và luôn đồng bộ với PHP Session qua API me.
 */
export function useAuth() {
  const isAuthenticated = computed(() => Boolean(user.value))
  const role = computed(() => user.value?.role ?? null)
  const isAdmin = computed(() => role.value === 'admin')
  const isUser = computed(() => role.value === 'user')

  function setUser(account) {
    user.value = account || null
    sessionChecked.value = true
  }

  function clearAuth() {
    user.value = null
    sessionChecked.value = true
  }

  /**
   * Kiểm tra phiên đăng nhập với Backend.
   * Gộp các lời gọi đồng thời để tránh gửi nhiều request me khi điều hướng.
   */
  async function ensureSession(force = false) {
    if (sessionChecked.value && !force) {
      return user.value
    }

    if (pendingSessionPromise) {
      return pendingSessionPromise
    }

    isCheckingSession.value = true
    pendingSessionPromise = (async () => {
      try {
        const response = await authService.me()
        setUser(response.data)
        return user.value
      } catch {
        clearAuth()
        return null
      } finally {
        isCheckingSession.value = false
        pendingSessionPromise = null
      }
    })()

    return pendingSessionPromise
  }

  async function login(loginId, password) {
    const response = await authService.login(loginId, password)
    setUser(response.data)
    return response.data
  }

  async function logout() {
    try {
      await authService.logout()
      clearAuth()
    } catch (error) {
      // Nếu phiên đã hết hiệu lực phía server (401), vẫn xóa trạng thái đăng nhập ở frontend.
      if (error?.status === 401) {
        clearAuth()
        return
      }
      throw error
    }
  }

  return {
    user,
    sessionChecked,
    isCheckingSession,
    isAuthenticated,
    role,
    isAdmin,
    isUser,
    setUser,
    clearAuth,
    ensureSession,
    login,
    logout,
  }
}
