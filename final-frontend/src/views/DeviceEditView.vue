<script setup>
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppHeader from '@/components/AppHeader.vue'
import DeviceFields from '@/components/DeviceFields.vue'
import devices from '@/services/deviceService'
import { API_BASE_URL } from '@/services/api'

const props = defineProps({ id: { type: String, required: true } })
const router = useRouter()
const form = ref(null)
const error = ref('')
const missingImages = ref(new Set())

watch(() => props.id, async (id, _, onCleanup) => {
  const request = new AbortController()
  onCleanup(() => request.abort())
  form.value = null
  error.value = ''
  missingImages.value.clear()
  try {
    const { data } = await devices.detail(id, request.signal)
    if (!request.signal.aborted) form.value = { ...data, available: data.available_flag }
  } catch (e) {
    if (request.signal.aborted) return
    if (e.status === 403) router.replace({ path: '/login', query: { reason: 'forbidden' } })
    else error.value = e.message
  }
}, { immediate: true })
</script>

<template>
  <div class="page-shell">
    <AppHeader />
    <main class="page-main">
      <section class="card" aria-labelledby="edit-heading">
        <h1 id="edit-heading" class="card-title">Sửa thiết bị</h1>
        <p v-if="error" class="alert alert-error" role="alert">{{ error }}</p>
        <p v-else-if="!form" role="status">Đang tải thông tin thiết bị…</p>
        <form v-else @submit.prevent>
          <fieldset disabled>
            <DeviceFields :form="form" :types="[{ id: form.device_type_id, code: form.type_code, name: form.type_name }]" />
          </fieldset>
          <h2>Ảnh hiện tại</h2>
          <p v-if="!form.images.length">Chưa có ảnh thiết bị.</p>
          <div class="images">
            <figure v-for="(image, index) in form.images" :key="image.id">
              <img v-if="!missingImages.has(image.id)" :src="API_BASE_URL + '/web/device/' + encodeURIComponent(image.file_name)"
                :alt="form.name + ' – ảnh ' + (index + 1)" @error="missingImages.add(image.id)" />
              <figcaption v-else>Ảnh {{ index + 1 }} không tải được.</figcaption>
            </figure>
          </div>
          <p>Chức năng lưu thay đổi đang được phát triển.</p>
        </form>
        <RouterLink :to="{ name: 'devices-search' }">Trở về danh sách thiết bị</RouterLink>
      </section>
    </main>
  </div>
</template>

<style scoped>
fieldset { padding: 0; margin: var(--space-4) 0; border: 0; min-width: 0; }
.images { display: flex; flex-wrap: wrap; gap: var(--space-3); }
figure { margin: 0; max-width: 100%; }
img { display: block; width: 160px; max-width: 100%; height: 120px; object-fit: contain; }
</style>
