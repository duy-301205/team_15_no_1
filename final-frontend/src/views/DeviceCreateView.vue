<script setup>
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppHeader from '@/components/AppHeader.vue'
import devices from '@/services/deviceService'

const router = useRouter()
const types = ref([])
const loading = ref(true)
const loadError = ref('')
const suggestion = ref('')
const pendingSuggestion = ref(false)
let suggestionVersion = 0

const form = reactive({ device_type_id: '', code: '', name: '', description: '', available: true })
const image = ref(null)
const preview = ref('')
const errors = ref({})
const message = ref('')
const confirmation = ref(null)
const created = ref(null)
const busy = ref(false)

function handleForbidden(error) {
  if (error.status === 403) router.replace({ path: '/login', query: { reason: 'forbidden' } })
}

async function loadTypes() {
  loading.value = true
  loadError.value = ''
  try {
    types.value = (await devices.types()).data.items
  } catch (error) {
    handleForbidden(error)
    loadError.value = error.message
  } finally {
    loading.value = false
  }
}

function changed(field) {
  delete errors.value[field]
  message.value = ''
}

async function changeType() {
  changed('device_type_id')
  changed('code')
  const version = ++suggestionVersion
  form.code = ''
  suggestion.value = ''
  pendingSuggestion.value = true
  try {
    const result = await devices.suggestCode(form.device_type_id)
    if (version === suggestionVersion) form.code = result.data.code
  } catch (error) {
    if (version === suggestionVersion) {
      handleForbidden(error)
      suggestion.value = error.message
    }
  } finally {
    if (version === suggestionVersion) pendingSuggestion.value = false
  }
}

function editCode() {
  ++suggestionVersion
  pendingSuggestion.value = false
  suggestion.value = ''
  changed('code')
}

function clearImage() {
  if (preview.value) URL.revokeObjectURL(preview.value)
  preview.value = ''
  image.value = null
}

function selectImage(event) {
  const file = event.target.files[0]
  if (!file) return
  changed('image')
  clearImage()
  event.target.value = ''
  if (!/\.(jpe?g|png|gif)$/i.test(file.name) || file.size > 2 * 1024 * 1024) {
    errors.value.image = 'Chọn một ảnh JPG, JPEG, PNG hoặc GIF tối đa 2 MB.'
    return
  }
  image.value = file
  preview.value = URL.createObjectURL(file)
}

function formData(values) {
  const data = new FormData()
  for (const field of ['device_type_id', 'code', 'name', 'description', 'available_flag']) {
    data.append(field, values[field])
  }
  if (image.value) data.append('image', image.value)
  return data
}

async function confirmInput() {
  if (busy.value || pendingSuggestion.value || !types.value.length) return
  busy.value = true
  errors.value = {}
  message.value = ''
  try {
    const result = await devices.validate(formData({ ...form, available_flag: form.available ? 1 : 0 }))
    confirmation.value = result.data
  } catch (error) {
    handleForbidden(error)
    errors.value = error.errors || {}
    message.value = error.message
  } finally {
    busy.value = false
  }
}

function editAgain() {
  confirmation.value = null
  message.value = ''
}

async function registerDevice() {
  if (busy.value || !confirmation.value || created.value) return
  busy.value = true
  message.value = ''
  try {
    const result = await devices.create(formData(confirmation.value))
    if (result.code !== 201 || !result.data?.id) {
      throw new Error('Chưa xác nhận được kết quả đăng ký. Hãy kiểm tra mã thiết bị.')
    }
    created.value = result.data
    clearImage()
  } catch (error) {
    handleForbidden(error)
    if (error.status === 422 || error.status === 413) {
      confirmation.value = null
      errors.value = error.errors || {}
    }
    message.value = error.message
  } finally {
    busy.value = false
  }
}

onMounted(loadTypes)
onBeforeUnmount(() => {
  ++suggestionVersion
  clearImage()
})
</script>

<template>
  <div class="page-shell">
    <AppHeader />
    <main class="page-main">
      <section class="card" aria-labelledby="device-title">
        <h1 id="device-title" class="card-title">Đăng ký thiết bị</h1>
        <p v-if="loading" role="status">Đang tải loại thiết bị…</p>
        <div v-else-if="loadError || !types.length">
          <p role="status">{{ loadError || 'Chưa có loại thiết bị để đăng ký.' }}</p>
          <button type="button" class="btn btn-secondary" @click="loadTypes">Tải lại</button>
        </div>
        <section v-else-if="created" aria-live="polite">
          <h2>Hoàn tất</h2>
          <p>Bạn đã đăng ký thành công thiết bị.</p>
          <p>{{ created.code }} – {{ created.name }}</p>
        </section>
        <section v-else-if="confirmation" :aria-busy="busy">
          <h2>Xác nhận thông tin thiết bị</h2>
          <dl>
            <dt>Loại thiết bị</dt><dd>{{ confirmation.device_type.code }} – {{ confirmation.device_type.name }}</dd>
            <dt>Mã thiết bị</dt><dd>{{ confirmation.code }}</dd>
            <dt>Tên thiết bị</dt><dd>{{ confirmation.name }}</dd>
            <dt>Mô tả thêm</dt><dd>{{ confirmation.description }}</dd>
            <dt>Khả dụng</dt><dd>{{ confirmation.available_flag ? 'Có' : 'Không' }}</dd>
            <dt>Ảnh thiết bị</dt><dd><img :src="preview" :alt="image.name" /></dd>
          </dl>
          <p v-if="message" class="alert alert-error" role="alert">{{ message }}</p>
          <footer>
            <button type="button" class="btn btn-secondary" :disabled="busy" @click="editAgain">Sửa lại</button>
            <button type="button" class="btn btn-primary" :disabled="busy" @click="registerDevice">
              {{ busy ? 'Đang đăng ký…' : 'Đăng ký' }}
            </button>
          </footer>
        </section>
        <form v-else novalidate @submit.prevent="confirmInput">
          <fieldset :disabled="busy">
            <div class="details">
              <label for="device-type">Loại thiết bị</label>
              <select id="device-type" v-model="form.device_type_id" class="form-control" required @change="changeType">
                <option disabled value="">Chọn loại thiết bị</option>
                <option v-for="type in types" :key="type.id" :value="type.id">{{ type.code }} – {{ type.name }}</option>
              </select>
              <small v-if="errors.device_type_id" class="form-error" role="alert">{{ errors.device_type_id }}</small>
              <label for="device-code">Mã thiết bị</label>
              <input id="device-code" v-model="form.code" class="form-control" required @input="editCode" />
              <small v-if="pendingSuggestion || suggestion" role="status">{{ suggestion || 'Đang lấy mã gợi ý…' }}</small>
              <small v-if="errors.code" class="form-error" role="alert">{{ errors.code }}</small>
              <label for="device-name">Tên thiết bị</label>
              <input id="device-name" v-model="form.name" class="form-control" required @input="changed('name')" />
              <small v-if="errors.name" class="form-error" role="alert">{{ errors.name }}</small>
              <label for="device-description">Mô tả thêm</label>
              <textarea id="device-description" v-model="form.description" class="form-control" rows="4" required @input="changed('description')"></textarea>
              <small v-if="errors.description" class="form-error" role="alert">{{ errors.description }}</small>
              <label><input v-model="form.available" type="checkbox" @change="changed('available_flag')" /> Khả dụng</label>
              <small v-if="errors.available_flag" class="form-error" role="alert">{{ errors.available_flag }}</small>
            </div>
            <div class="details">
              <label for="device-image">Ảnh thiết bị</label>
              <input id="device-image" type="file" accept=".jpg,.jpeg,.png,.gif" @change="selectImage" />
              <small>JPG, JPEG, PNG hoặc GIF · Tối đa 2 MB</small>
              <img v-if="preview" :src="preview" alt="Ảnh thiết bị đã chọn" />
              <small v-if="image">{{ image.name }}</small>
              <small v-if="errors.image" class="form-error" role="alert">{{ errors.image }}</small>
            </div>
          </fieldset>
          <p v-if="message" class="alert alert-error" role="alert">{{ message }}</p>
          <footer><button type="submit" class="btn btn-primary" :disabled="busy || pendingSuggestion">
            {{ busy ? 'Đang kiểm tra…' : 'Xác nhận' }}
          </button></footer>
        </form>
        <RouterLink v-if="!busy" :to="{ name: 'admin-home' }">Trở về trang chủ</RouterLink>
      </section>
    </main>
  </div>
</template>

<style scoped>
fieldset { border: 0; padding: 0; margin: var(--space-5) 0; display: grid; grid-template-columns: 3fr 2fr; gap: var(--space-5); min-width: 0; }
.details { display: flex; flex-direction: column; align-items: stretch; gap: var(--space-2); min-width: 0; }
label { font-weight: 600; margin-top: var(--space-2); }
textarea.form-control { height: auto; resize: vertical; }
img { width: 100%; height: 180px; object-fit: contain; background: var(--color-surface-muted); }
small { overflow-wrap: anywhere; }
dt { font-weight: 600; margin-top: var(--space-3); }
dd { margin: var(--space-1) 0; white-space: pre-wrap; overflow-wrap: anywhere; }
footer { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-4) 0; }
@media (max-width: 700px) { fieldset { grid-template-columns: minmax(0, 1fr); } }
</style>
