<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { ApiError } from '@/services/api'

const route = useRoute()
const router = useRouter()
const { login } = useAuth()

const loginId = ref('')
const password = ref('')
const showPassword = ref(false)
const isSubmitting = ref(false)
const generalError = ref('')
const fieldErrors = reactive({
  login: '',
  password: '',
})

onMounted(() => {
  if (route.query.reason === 'forbidden') {
    generalError.value = 'Bạn không có quyền truy cập trang vừa yêu cầu.'
  }
})

function validateForm() {
  const trimmedLogin = loginId.value.trim()
  let valid = true

  fieldErrors.login = ''
  fieldErrors.password = ''

  if (trimmedLogin === '') {
    fieldErrors.login = 'Hãy nhập tên đăng nhập'
    valid = false
  } else if (trimmedLogin.length < 4) {
    fieldErrors.login = 'Hãy nhập tên đăng nhập tối thiểu 4 ký tự'
    valid = false
  }

  if (password.value === '') {
    fieldErrors.password = 'Hãy nhập mật khẩu'
    valid = false
  } else if (password.value.length < 6) {
    fieldErrors.password = 'Hãy nhập mật khẩu tối thiểu 6 ký tự'
    valid = false
  }

  return valid
}

async function handleSubmit() {
  if (isSubmitting.value) {
    return
  }

  generalError.value = ''
  if (!validateForm()) {
    return
  }

  isSubmitting.value = true
  try {
    const account = await login(loginId.value.trim(), password.value)
    if (account?.role === 'admin') {
      await router.replace('/admin')
    } else if (account?.role === 'user') {
      await router.replace('/user')
    }
  } catch (error) {
    if (error instanceof ApiError) {
      if (error.status === 422) {
        fieldErrors.login = error.errors.login || ''
        fieldErrors.password = error.errors.password || ''
        if (!fieldErrors.login && !fieldErrors.password && error.message) {
          generalError.value = error.message
        }
      } else {
        // Giữ nguyên thông báo lỗi trả về từ Backend (401, 403, 500) hoặc lỗi mất kết nối.
        generalError.value = error.message
      }
    } else {
      generalError.value = 'Đã xảy ra lỗi không xác định. Vui lòng thử lại.'
    }
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <div class="login-page">
    <main class="login-container">
      <div class="login-brand">
        <span class="login-badge">No1</span>
        <p class="login-system-name">Hệ thống quản lý mượn và trả thiết bị</p>
      </div>

      <section class="card login-card" aria-labelledby="login-heading">
        <div class="login-card-head">
          <h1 id="login-heading" class="card-title">Đăng nhập</h1>
          <p class="card-subtitle">Nhập tài khoản được cấp hoặc email giáo viên để tiếp tục.</p>
        </div>

        <div v-if="generalError" class="alert alert-error" role="alert">
          {{ generalError }}
        </div>

        <form novalidate @submit.prevent="handleSubmit">
          <div class="form-group">
            <label for="login-input" class="form-label">Người dùng</label>
            <p v-if="fieldErrors.login" class="form-error" role="alert">
              {{ fieldErrors.login }}
            </p>
            <input
              id="login-input"
              v-model="loginId"
              type="text"
              class="form-control"
              :class="{ 'is-invalid': Boolean(fieldErrors.login) }"
              autocomplete="username"
              placeholder="Nhập tên đăng nhập hoặc email"
              :disabled="isSubmitting"
            />
          </div>

          <div class="form-group">
            <label for="password-input" class="form-label">Mật khẩu</label>
            <p v-if="fieldErrors.password" class="form-error" role="alert">
              {{ fieldErrors.password }}
            </p>
            <div class="password-field">
              <input
                id="password-input"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                class="form-control password-input"
                :class="{ 'is-invalid': Boolean(fieldErrors.password) }"
                autocomplete="current-password"
                placeholder="Nhập mật khẩu"
                :disabled="isSubmitting"
              />
              <button
                type="button"
                class="password-toggle"
                :aria-label="showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'"
                :aria-pressed="showPassword"
                :disabled="isSubmitting"
                @click="showPassword = !showPassword"
              >
                <svg
                  v-if="!showPassword"
                  viewBox="0 0 24 24"
                  width="18"
                  height="18"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="2"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  aria-hidden="true"
                >
                  <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                  <circle cx="12" cy="12" r="3" />
                </svg>
                <svg
                  v-else
                  viewBox="0 0 24 24"
                  width="18"
                  height="18"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="2"
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  aria-hidden="true"
                >
                  <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94" />
                  <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" />
                  <line x1="1" y1="1" x2="23" y2="23" />
                </svg>
              </button>
            </div>
          </div>

          <div class="forgot-link">
            <RouterLink :to="{ name: 'forgot-password' }">Quên mật khẩu?</RouterLink>
          </div>
          <div class="login-actions">
            <button type="submit" class="btn btn-primary btn-block" :disabled="isSubmitting">
              {{ isSubmitting ? 'Đang đăng nhập...' : 'Đăng nhập' }}
            </button>
            <p class="login-register">
              Chưa có tài khoản? <RouterLink :to="{ name: 'register' }">Đăng ký</RouterLink>
            </p>
          </div>
        </form>
      </section>
    </main>
  </div>
</template>

<style scoped>
.login-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--space-6) var(--space-4);
  background: linear-gradient(180deg, #eff6ff 0%, #f1f5f9 100%);
}

.login-container {
  width: 100%;
  max-width: 420px;
}

.login-brand {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
}

.login-badge {
  padding: 3px 9px;
  border-radius: var(--radius-sm);
  background-color: var(--color-primary);
  color: #ffffff;
  font-size: 12px;
  font-weight: 700;
}

.login-system-name {
  margin: 0;
  font-size: 14px;
  font-weight: 700;
  color: var(--color-text);
}

.login-card {
  box-shadow: var(--shadow-md);
}

.login-card-head {
  margin-bottom: var(--space-5);
}

.login-actions {
  margin-top: var(--space-5);
}

.forgot-link {
  margin-top: var(--space-3);
  text-align: right;
}

.login-register {
  margin: var(--space-4) 0 0;
  color: var(--color-text-muted);
  text-align: center;
}

.login-register a {
  font-weight: 600;
  text-underline-offset: 0.18em;
}

.password-field {
  position: relative;
  display: flex;
  align-items: center;
}

.password-input {
  padding-right: 40px;
}

.password-toggle {
  position: absolute;
  right: 6px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  padding: 0;
  border: 0;
  border-radius: var(--radius-sm);
  background: transparent;
  color: var(--color-text-muted);
  cursor: pointer;
  transition: color 0.15s ease, background-color 0.15s ease;
}

.password-toggle:hover:not(:disabled) {
  color: var(--color-primary);
  background-color: var(--color-primary-soft);
}

.password-toggle:focus-visible {
  outline: none;
  box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.25);
}

.password-toggle:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

@media (max-width: 480px) {
  .login-page {
    padding: var(--space-4) var(--space-3);
  }
}
</style>
