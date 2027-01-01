<script setup>
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '@/services/api'

const route = useRoute()
const state = ref('loading')
const message = ref('')

watch(() => route.query.token, async (token, _previousToken, onCleanup) => {
  const request = new AbortController()
  onCleanup(() => request.abort())
  state.value = 'loading'
  message.value = ''

  try {
    const result = await api.post('/user/activate.php', undefined, {
      params: { token: typeof token === 'string' ? token : '' },
      signal: request.signal,
    })
    if (request.signal.aborted) return
    state.value = 'activated'
    message.value = result.message
  } catch (error) {
    if (request.signal.aborted) return
    state.value = error.status === 410 ? 'expired' : 'failed'
    message.value = error.message
  }
}, { immediate: true })
</script>

<template>
  <div class="auth-page">
    <main class="auth-container">
      <div class="auth-brand">
        <span class="auth-badge">No1</span>
        <p class="auth-system-name">Hệ thống quản lý mượn và trả thiết bị</p>
      </div>

      <section class="card auth-card" aria-labelledby="activation-heading">
        <h1 id="activation-heading" class="card-title">Kích hoạt email</h1>
        <p role="status" class="activation-message">
          {{ state === 'loading' ? 'Đang kiểm tra liên kết kích hoạt…' : message }}
        </p>
        <RouterLink v-if="state === 'activated'" :to="{ name: 'login' }" class="btn btn-primary">
          Đăng nhập
        </RouterLink>
        <RouterLink v-else-if="state === 'expired'" :to="{ name: 'register' }" class="btn btn-primary">
          Đăng ký lại
        </RouterLink>
      </section>
    </main>
  </div>
</template>

<style scoped>
.activation-message {
  margin-block: var(--space-4);
}
</style>
