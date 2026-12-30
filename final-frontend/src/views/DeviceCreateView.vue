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
const validated = ref(false)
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
  validated.value = false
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

async function confirmInput() {
  if (busy.value || pendingSuggestion.value || !types.value.length) return
  busy.value = true
  validated.value = false
  errors.value = {}
  message.value = ''
  const data = new FormData()
  for (const field of ['device_type_id', 'code', 'name', 'description']) data.append(field, form[field])
  data.append('available_flag', form.available ? '1' : '0')
  if (image.value) data.append('image', image.value)
  try {
    await devices.validate(data)
    validated.value = true
  } catch (error) {
    handleForbidden(error)
    errors.value = error.errors || {}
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
          <p v-if="validated" class="alert alert-info" role="status">Thông tin thiết bị hợp lệ.</p>
          <footer><button type="submit" class="btn btn-primary" :disabled="busy || pendingSuggestion">
            {{ busy ? 'Đang kiểm tra…' : 'Xác nhận' }}
          </button></footer>
        </form>
        <RouterLink :to="{ name: 'admin-home' }">Trở về trang chủ</RouterLink>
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
footer { margin: var(--space-4) 0; }
@media (max-width: 700px) { fieldset { grid-template-columns: minmax(0, 1fr); } }
</style>
