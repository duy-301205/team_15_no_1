<script setup>
import { computed, ref, watch } from 'vue'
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
const types = ref([])
const confirmed = ref(null)
const completed = ref(false)
const busy = ref(false)
const errors = ref({})
const message = ref('')
const file = ref(null)
const preview = ref('')
const suggesting = ref(false)
let suggestionVersion = 0
let signal

const retainedImages = computed(() => {
  const images = confirmed.value?.images ?? form.value?.images ?? []
  return file.value ? images.slice(1) : images
})

function setFile(next) {
  if (preview.value) URL.revokeObjectURL(preview.value)
  file.value = next
  preview.value = next ? URL.createObjectURL(next) : ''
  delete errors.value.image
}

function editCode() {
  ++suggestionVersion
  suggesting.value = false
  delete errors.value.code
}

async function changeType() {
  editCode()
  const version = suggestionVersion
  delete errors.value.device_type_id
  suggesting.value = true
  try {
    const { data } = await devices.suggestCode(form.value.device_type_id)
    if (version === suggestionVersion) form.value.code = data.code
  } catch (e) {
    if (version === suggestionVersion) errors.value.code = e.message
  } finally {
    if (version === suggestionVersion) suggesting.value = false
  }
}

async function submit() {
  if (busy.value || suggesting.value || completed.value || error.value || !form.value) return
  const current = signal
  busy.value = true
  message.value = ''
  errors.value = {}
  const values = confirmed.value || { ...form.value, available_flag: Number(form.value.available) }
  const body = new FormData()
  for (const key of ['code', 'device_type_id', 'name', 'description', 'available_flag']) body.append(key, values[key])
  if (file.value) body.append('image', file.value)
  try {
    if (confirmed.value) {
      await devices.update(props.id, body, current)
      if (!current.aborted) {
        completed.value = true
        setFile(null)
      }
    } else {
      const { data } = await devices.validateUpdate(props.id, body, current)
      if (!current.aborted) confirmed.value = data
    }
  } catch (e) {
    if (current.aborted) return
    if (e.status === 403) router.replace({ path: '/login', query: { reason: 'forbidden' } })
    else if ([409, 404].includes(e.status)) error.value = e.message
    else {
      message.value = e.message
      errors.value = e.errors || {}
      if ([413, 422].includes(e.status)) confirmed.value = null
    }
  } finally {
    if (!current.aborted) busy.value = false
  }
}

watch(() => props.id, async (id, _, onCleanup) => {
  const request = new AbortController()
  signal = request.signal
  onCleanup(() => {
    request.abort()
    ++suggestionVersion
    setFile(null)
  })
  form.value = null
  confirmed.value = null
  completed.value = busy.value = suggesting.value = false
  errors.value = {}
  message.value = ''
  error.value = ''
  missingImages.value.clear()
  try {
    const [detail, options] = await Promise.all([devices.detail(id, signal), devices.types()])
    if (!request.signal.aborted) {
      types.value = options.data.items
      form.value = { ...detail.data, available: detail.data.available_flag }
    }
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
        <section v-else-if="completed" role="status">
          <h2>Hoàn tất</h2><p>Đã cập nhật thiết bị {{ confirmed.code }} – {{ confirmed.name }}.</p>
        </section>
        <form v-else novalidate @submit.prevent="submit">
          <h2>{{ confirmed ? 'Xác nhận thông tin' : 'Nhập thông tin' }}</h2>
          <fieldset v-if="!confirmed" :disabled="busy">
            <DeviceFields :form="form" :types="types" :errors="errors" :pending-suggestion="suggesting"
              @edit-code="editCode" @change-type="changeType" @changed="key => delete errors[key]" />
            <label for="replacement">Thay ảnh đại diện (tùy chọn)</label>
            <input id="replacement" type="file" accept=".jpg,.jpeg,.png,.gif"
              @change="event => { if (event.target.files[0]) setFile(event.target.files[0]); event.target.value = '' }" />
            <small>JPG, JPEG, PNG hoặc GIF · Tối đa 2 MiB</small>
            <button v-if="file" type="button" @click="setFile(null)">Bỏ ảnh đã chọn</button>
            <small v-if="errors.image" class="form-error" role="alert">{{ errors.image }}</small>
          </fieldset>
          <dl v-else>
            <dt>Mã thiết bị</dt><dd>{{ confirmed.code }}</dd>
            <dt>Tên thiết bị</dt><dd>{{ confirmed.name }}</dd>
            <dt>Loại thiết bị</dt><dd>{{ confirmed.device_type.name }}</dd>
            <dt>Mô tả</dt><dd>{{ confirmed.description }}</dd>
            <dt>Khả dụng</dt><dd>{{ confirmed.available_flag ? 'Khả dụng' : 'Đang hỏng' }}</dd>
          </dl>
          <h2>Ảnh thiết bị</h2>
          <p v-if="!file && !retainedImages.length">Chưa có ảnh thiết bị.</p>
          <div class="images">
            <figure v-if="file"><img :src="preview" alt="Ảnh đại diện mới" /><figcaption>{{ file.name }}</figcaption></figure>
            <figure v-for="(image, index) in retainedImages" :key="image.id">
              <img v-if="!missingImages.has(image.id)" :src="API_BASE_URL + '/web/device/' + encodeURIComponent(image.file_name)"
                :alt="form.name + ' – ảnh ' + (index + 1)" @error="missingImages.add(image.id)" />
              <figcaption v-else>Ảnh {{ index + 1 }} không tải được.</figcaption>
            </figure>
          </div>
          <p v-if="message" role="alert" class="alert alert-error">{{ message }}</p>
          <footer>
            <button v-if="confirmed" class="btn btn-secondary" type="button" :disabled="busy" @click="confirmed = null; message = ''">Sửa lại</button>
            <button class="btn btn-primary" type="submit" :disabled="busy || suggesting">
              {{ busy ? 'Đang xử lý…' : confirmed ? 'Cập nhật' : 'Xác nhận' }}
            </button>
          </footer>
        </form>
        <RouterLink v-if="!busy" :to="{ name: 'devices-search' }">Trở về danh sách thiết bị</RouterLink>
      </section>
    </main>
  </div>
</template>

<style scoped>
fieldset { padding: 0; margin: var(--space-4) 0; border: 0; min-width: 0; }
.images { display: flex; flex-wrap: wrap; gap: var(--space-3); }
figure { margin: 0; max-width: 100%; }
img { display: block; width: 160px; max-width: 100%; height: 120px; object-fit: contain; }
footer { display:flex; flex-wrap:wrap; gap:var(--space-2); margin:var(--space-4) 0; }
dd, figcaption { white-space:pre-wrap; overflow-wrap:anywhere; }
</style>
