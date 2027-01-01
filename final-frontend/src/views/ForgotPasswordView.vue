<script setup>
import { ref } from 'vue'
import { api } from '@/services/api'

const email = ref('')
const busy = ref(false)
const emailError = ref('')
const error = ref('')
const notice = ref('')

async function submit() {
  if (busy.value) return
  busy.value = true
  emailError.value = ''
  error.value = ''
  notice.value = ''
  try {
    const result = await api.post('/app/controller/auth.php', { email: email.value }, {
      params: { action: 'request-password-reset' },
      skipUnauthorizedHandler: true,
    })
    notice.value = result.message
  } catch (failure) {
    emailError.value = failure.errors?.email ?? ''
    if (!emailError.value) error.value = failure.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="auth-page">
    <main class="auth-container">
      <div class="auth-brand">
        <span class="auth-badge">No1</span>
        <p class="auth-system-name">Hệ thống quản lý mượn và trả thiết bị</p>
      </div>

      <section class="card auth-card" aria-labelledby="forgot-heading">
        <div class="auth-card-head">
          <h1 id="forgot-heading" class="card-title">Quên mật khẩu</h1>
          <p class="card-subtitle">Nhập email đã đăng ký để gửi yêu cầu cấp lại mật khẩu tới quản trị viên.</p>
        </div>
        <form class="forgot-form" novalidate @submit.prevent="submit">
          <p v-if="notice" class="alert alert-info" role="status">{{ notice }}</p>
          <p v-if="error" class="alert alert-error" role="alert">{{ error }}</p>
          <div class="form-group">
            <label class="form-label" for="forgot-email">Email</label>
            <input
              id="forgot-email"
              v-model="email"
              type="email"
              autocomplete="email"
              placeholder="Ví dụ: giaovien@example.com"
              class="form-control"
              :class="{ 'is-invalid': emailError }"
              :aria-invalid="Boolean(emailError)"
              :aria-describedby="emailError ? 'forgot-email-error' : undefined"
              :disabled="busy"
              @input="emailError = ''"
            />
            <p v-if="emailError" id="forgot-email-error" class="form-error" role="alert">{{ emailError }}</p>
          </div>
          <button type="submit" class="btn btn-primary btn-block" :disabled="busy">
            {{ busy ? 'Đang gửi…' : 'Gửi yêu cầu' }}
          </button>
          <p class="forgot-login"><RouterLink :to="{ name: 'login' }">Quay lại đăng nhập</RouterLink></p>
        </form>
      </section>
    </main>
  </div>
</template>

<style scoped>
.auth-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--space-6) var(--space-4);
  background: linear-gradient(180deg, #eff6ff 0%, #f1f5f9 100%);
}

.auth-container {
  width: 100%;
  max-width: 420px;
}

.auth-brand {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
}

.auth-badge {
  padding: 3px 9px;
  border-radius: var(--radius-sm);
  background-color: var(--color-primary);
  color: #ffffff;
  font-size: 12px;
  font-weight: 700;
}

.auth-system-name {
  margin: 0;
  font-size: 14px;
  font-weight: 700;
  color: var(--color-text);
}

.auth-card {
  box-shadow: var(--shadow-md);
}

.auth-card-head {
  margin-bottom: var(--space-4);
}

.forgot-form .form-group {
  margin-bottom: var(--space-4);
}

.form-error {
  margin: var(--space-1) 0 0;
}

.forgot-login {
  margin: var(--space-4) 0 0;
  text-align: center;
}

.forgot-login a {
  font-weight: 600;
  text-underline-offset: 0.18em;
}

@media (max-width: 480px) {
  .auth-page {
    padding: var(--space-4) var(--space-3);
  }
}
</style>
