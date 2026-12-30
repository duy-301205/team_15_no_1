<script setup>
import { computed, nextTick, onMounted, onBeforeUnmount, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import classrooms from '@/services/classroomService'
import AppHeader from '@/components/AppHeader.vue'

import { API_BASE_URL } from '@/services/api'

const props = defineProps({ editId: String })
const loaded = ref(!props.editId)
const unavailable = ref(false)
const version = ref('')
const currentAvatar = ref('')
const room = reactive({ name: '', building: '', description: '' })
const buildings = ['A5', 'T3', 'T4', 'T5']
const steps = ['Nhập thông tin', 'Xác nhận', 'Hoàn tất']

const avatarInput = ref(null)
const avatar = ref(null)
const previewUrl = ref('')
const imageError = ref('')

const router = useRouter()
const form = ref(null)
const busy = ref(false)
const errors = ref({})
const message = ref('')
const confirmation = ref(null)
const confirmationTitle = ref(null)
const completed = ref(false)
const successTitle = ref(null)
const currentStep = computed(() => {
  if (completed.value) return 2
  return confirmation.value ? 1 : 0
})

onMounted(async () => {
  if (!props.editId) return
  try {
    const { data } = await classrooms.detail(props.editId)
    for (const key of Object.keys(room)) room[key] = data[key]
    currentAvatar.value = data.avatar ? API_BASE_URL + '/web/avatar/' + encodeURIComponent(data.avatar) : ''
    version.value = data.version
    loaded.value = true
  } catch (error) {
    if (error.status === 403) await router.replace({ path: '/login', query: { reason: 'forbidden' } })
    unavailable.value = true
    message.value = error.message
  }
})

async function editRoom() {
  message.value = ''
  confirmation.value = null
  await nextTick()
  form.value?.querySelector('#room-name')?.focus()
}
const avatarError = computed(() => imageError.value || errors.value.avatar)

function clearError(field) {
  delete errors.value[field]
  // Tên phòng chỉ trùng khi xét cùng tòa nhà.
  if (field === 'building' && room.name.trim() && Array.from(room.name.trim()).length <= 100) {
    delete errors.value.name
  }
  message.value = ''
}

async function submitRoom(action) {
  if (busy.value || completed.value || (props.editId && imageError.value)) return
  const creating = action === 'create'
  if (creating && !confirmation.value) return
  busy.value = true
  message.value = ''
  errors.value = {}
  const data = new FormData()
  for (const [key, value] of Object.entries(creating ? confirmation.value : room)) data.append(key, value.trim())
  if (props.editId) data.set('version', version.value)
  if (avatar.value) data.append('avatar', avatar.value)

  try {
    if (creating) {
      const result = props.editId ? await classrooms.update(props.editId, data) : await classrooms.create(data)
      if (result.code !== (props.editId ? 200 : 201) || !result.data?.id) {
        throw new Error('Chưa xác nhận được kết quả lưu. Hãy kiểm tra danh sách phòng học.')
      }
      completed.value = true
      clearImage()
    } else {
      const result = props.editId ? await classrooms.validateUpdate(props.editId, data) : await classrooms.validate(data)
      if (imageError.value || (!props.editId && !avatar.value)) return
      confirmation.value = result.data
    }
  } catch (error) {
    if (error.status === 403) {
      await router.replace({ path: '/login', query: { reason: 'forbidden' } })
    } else if (props.editId && [404, 409].includes(error.status)) {
      unavailable.value = true
      message.value = error.message
    } else if (error.status === 422 && Object.keys(error.errors || {}).length) {
      confirmation.value = null
      errors.value = error.errors
    } else {
      if (error.status === 413) confirmation.value = null
      message.value = error.message || 'Không thể xử lý yêu cầu. Vui lòng thử lại.'
    }
  } finally {
    busy.value = false
  }
  await nextTick()
  if (completed.value) successTitle.value?.focus()
  else if (confirmation.value) confirmationTitle.value?.focus()
  else form.value?.querySelector('[aria-invalid="true"]')?.focus()
}

function clearImage() {
  clearError('avatar')
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = ''
  avatar.value = null
  imageError.value = ''
}

function selectImage(event) {
  const file = event.target.files[0]
  if (!file) return
  // Giữ File trong Vue để có thể chọn lại cùng tệp sau khi bỏ ảnh.
  event.target.value = ''
  clearImage()
  if (!/\.(jpe?g|png|gif)$/i.test(file.name) || !['image/jpeg', 'image/png', 'image/gif'].includes(file.type)) {
    imageError.value = 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.'
    return
  }
  if (file.size > 2 * 1024 * 1024) {
    imageError.value = 'Avatar không vượt quá 2MB.'
    return
  }
  avatar.value = file
  previewUrl.value = URL.createObjectURL(file)
}

function handlePreviewError(event) {
  if (event.target.src !== previewUrl.value) return
  clearImage()
  imageError.value = 'Không thể đọc ảnh. Hãy chọn ảnh khác.'
}

onBeforeUnmount(clearImage)
</script>

<template>
  <div class="page-shell">
    <AppHeader />
    <main class="page-main">
      <nav class="breadcrumb" aria-label="Đường dẫn">
        <RouterLink :to="{ name: 'admin-home' }">Trang chủ</RouterLink>
        <span aria-hidden="true">/</span>
        <RouterLink :to="{ name: 'classrooms-search' }">Phòng học</RouterLink>
        <span aria-hidden="true">/</span>
        <strong aria-current="page">{{ editId ? 'Sửa' : 'Đăng ký' }}</strong>
      </nav>

      <section class="card" aria-labelledby="create-title">
        <h1 id="create-title">{{ editId ? 'Sửa phòng học' : 'Đăng ký phòng học' }}</h1>
        <ol class="steps" aria-label="Tiến trình">
          <li v-for="(label, index) in steps" :key="label"
            :class="{ done: completed || index < currentStep }" :aria-current="index === currentStep ? 'step' : undefined">
            <span aria-hidden="true">{{ completed || index < currentStep ? '✓' : index + 1 }}</span>{{ label }}
          </li>
        </ol>

        <div v-if="unavailable">
          <p class="alert alert-error" role="alert">{{ message }}</p>
          <RouterLink :to="{ name: 'classrooms-search' }">Trở về danh sách phòng học</RouterLink>
        </div>
        <p v-else-if="!loaded" role="status">Đang tải phòng học…</p>
        <section v-else-if="completed" class="success" aria-labelledby="success-title">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="m5 12 4 4L19 6" />
          </svg>
          <h2 id="success-title" ref="successTitle" tabindex="-1">{{ editId ? 'Bạn đã cập nhật thành công phòng học.' : 'Bạn đã đăng ký thành công phòng học.' }}</h2>
          <p>{{ confirmation.name }} · Tòa {{ confirmation.building }}</p>
          <RouterLink v-if="editId" class="btn btn-primary" :to="{ name: 'classrooms-search' }">Trở về danh sách phòng học</RouterLink>
          <RouterLink v-else class="btn btn-primary" :to="{ name: 'admin-home' }">Trở về trang chủ</RouterLink>
        </section>

        <section v-else-if="confirmation" class="confirmation" :aria-busy="busy" aria-labelledby="confirmation-title">
          <h2 id="confirmation-title" ref="confirmationTitle" tabindex="-1">Xác nhận thông tin phòng học</h2>
          <p v-if="message" class="alert alert-error" role="alert">{{ message }}</p>
          <div class="fields">
            <dl class="details">
              <div>
                <dt>Tên phòng học</dt>
                <dd>{{ confirmation.name }}</dd>
              </div>
              <div>
                <dt>Tòa nhà</dt>
                <dd>{{ confirmation.building }}</dd>
              </div>
              <div>
                <dt>Mô tả chi tiết</dt>
                <dd>{{ confirmation.description }}</dd>
              </div>
            </dl>
            <figure>
              <figcaption>Ảnh đại diện</figcaption>
              <img :src="previewUrl || currentAvatar" class="preview" :alt="'Ảnh phòng học ' + confirmation.name" />
              <small class="file-name">{{ avatar?.name }}</small>
            </figure>
          </div>
          <footer>
            <button type="button" class="btn btn-secondary" :disabled="busy" @click="editRoom">Sửa lại</button>
            <button type="button" class="btn btn-primary" :disabled="busy" @click="submitRoom('create')">
              {{ busy ? 'Đang lưu…' : (editId ? 'Cập nhật' : 'Đăng ký') }}
            </button>
          </footer>
        </section>

        <form v-else ref="form" novalidate :aria-busy="busy" @submit.prevent="submitRoom('validate')">
          <p v-if="message" class="alert alert-error" role="alert">{{ message }}</p>
          <div class="fields">
            <div class="details">
              <div>
                <label class="form-label" for="room-name">Tên phòng học <span>*</span></label>
                <p v-if="errors.name" id="name-error" class="form-error" role="alert">{{ errors.name }}</p>
                <input id="room-name" :disabled="busy" :class="{ 'is-invalid': errors.name }"
                  :aria-invalid="Boolean(errors.name)" @input="clearError('name')" v-model="room.name" class="form-control" required
                  :aria-describedby="errors.name ? 'name-error' : undefined" placeholder="Ví dụ: Phòng thực hành 12" />
              </div>
              <div>
                <label class="form-label" for="building">Tòa nhà <span>*</span></label>
                <p v-if="errors.building" id="building-error" class="form-error" role="alert">{{ errors.building }}</p>
                <select id="building" :disabled="busy" :class="{ 'is-invalid': errors.building }"
                  :aria-invalid="Boolean(errors.building)" @change="clearError('building')" :aria-describedby="errors.building ? 'building-error' : undefined" v-model="room.building" class="form-control" required>
                  <option value="" disabled>Chọn tòa nhà</option>
                  <option v-for="building in buildings" :key="building">{{ building }}</option>
                </select>
              </div>
              <div>
                <label class="form-label" for="description">Mô tả chi tiết <span>*</span></label>
                <p v-if="errors.description" id="description-error" class="form-error" role="alert">{{ errors.description }}</p>
                <textarea id="description" :disabled="busy" :class="{ 'is-invalid': errors.description }"
                  :aria-invalid="Boolean(errors.description)" @input="clearError('description')" v-model="room.description" class="form-control" required
                  placeholder="Số chỗ ngồi, trang thiết bị trong phòng…"
                  :aria-describedby="errors.description ? 'description-error description-count' : 'description-count'"></textarea>
                <div id="description-count">{{ Array.from(room.description).length }}/1000</div>
              </div>
            </div>

            <div>
              <div class="form-label" id="avatar-label">Ảnh đại diện <span v-if="!editId">*</span></div>
              <div class="image-area" :class="{ 'is-invalid': avatarError }" role="group" aria-labelledby="avatar-label">
                <input id="avatar" ref="avatarInput" type="file" hidden :disabled="busy"
                  accept=".jpg,.jpeg,.png,.gif" @change="selectImage" />
                <img v-if="previewUrl || currentAvatar" :key="previewUrl" :src="previewUrl || currentAvatar" class="preview"
                  alt="Ảnh phòng học đã chọn" @error="handlePreviewError" />
                <svg v-else width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                  stroke-width="1.5" stroke-linejoin="round" aria-hidden="true">
                  <rect x="3" y="3" width="18" height="18" rx="3" />
                  <circle cx="8.5" cy="8.5" r="1.75" />
                  <path d="m3 17 5-4 3 2 5-6 5 6" />
                </svg>
                <small v-if="avatar" class="file-name" role="status">{{ avatar.name }}</small>
                <p v-if="avatarError" id="avatar-error" class="form-error" role="alert">{{ avatarError }}</p>
                <div class="image-actions">
                  <button class="btn btn-secondary" type="button" :disabled="busy"
                    :aria-invalid="Boolean(avatarError)" :aria-describedby="avatarError ? 'avatar-error' : undefined"
                    @click="avatarInput.click()">
                    {{ avatar ? 'Đổi ảnh' : 'Chọn ảnh' }}
                  </button>
                  <button v-if="avatar || (editId && imageError)" class="btn btn-secondary remove-image" type="button" :disabled="busy"
                    @click="clearImage">Bỏ ảnh</button>
                </div>
                <small>JPG, JPEG, PNG hoặc GIF · Tối đa 2 MB</small>
              </div>
            </div>
          </div>
          <footer>
            <RouterLink class="btn btn-secondary" :to="{ name: 'classrooms-search' }">Hủy</RouterLink>
            <button class="btn btn-primary" type="submit" :disabled="busy">
              {{ busy ? 'Đang kiểm tra…' : 'Xác nhận' }}
            </button>
          </footer>
        </form>
      </section>
    </main>
  </div>
</template>

<style scoped>
.breadcrumb, footer { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.breadcrumb { font-size: 14px; margin-bottom: 16px; }
.breadcrumb span, small, #description-count { color: var(--color-text-muted); }
h1 { margin: 0; font-size: 24px; }
.steps {
  display: flex;
  align-items: center;
  list-style: none;
  padding: 16px 24px;
  margin: 20px 0 24px;
  background: var(--color-surface-muted);
  border-radius: var(--radius-md);
}
.steps li { display: flex; align-items: center; gap: 10px; font-size: 14px; color: var(--color-text-secondary); }
.steps li:not(:last-child) { flex: 1; }
.steps li:not(:last-child)::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--color-border-strong);
  margin: 0 20px 0 10px;
}
.steps span { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: var(--color-border); }
.steps [aria-current] { color: var(--color-primary-hover); font-weight: 600; }
.steps [aria-current] span { color: white; background: var(--color-primary); }
.steps .done span { background: #dcfce7; color: #15803d; font-weight: 700; }
.steps .done:not(:last-child)::after { background: #86cfaa; }
.fields { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 32px; }
.card :is(input, select, textarea, button, h2) { scroll-margin-top: 96px; }
.card :is(h1, h2) { text-wrap: balance; }
.card .btn { min-height: 44px; }
.card .form-error, .card small { font-size: 13px; line-height: 1.5; }
.details { display: grid; gap: 18px; }
.confirmation h2 { margin: 0 0 20px; font-size: 18px; }
.confirmation h2:focus, .success h2:focus { outline: none; }
.success { text-align: center; padding: 24px 0; overflow-wrap: anywhere; }
.success svg {
  width: 64px;
  height: 64px;
  padding: 14px;
  border-radius: 50%;
  background: #dcfce7;
  fill: none;
  stroke: #15803d;
  stroke-width: 2.5;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.success h2 { font-size: 20px; margin: 16px 0 8px; }
.success p { color: var(--color-text-secondary); margin: 0 0 24px; }
.success a { text-decoration: none; }
.confirmation .fields { align-items: start; }
.confirmation dl, .confirmation figure { min-width: 0; margin: 0; overflow-wrap: anywhere; }
.confirmation dt, .confirmation figcaption {
  font-size: 14px;
  font-weight: 600;
  color: var(--color-text-secondary);
}
.confirmation dd { margin: 6px 0 0; white-space: pre-wrap; line-height: 1.6; }
.confirmation .preview { display: block; margin: 8px 0; background: var(--color-surface-muted); }
.form-label { margin-bottom: 7px; font-size: 14px; }
.form-label span { color: var(--color-danger); }
textarea.form-control { height: 120px; min-height: 90px; resize: vertical; padding: 10px 12px; }
#description-count { margin-top: 4px; text-align: right; font-size: 12px; }
.image-area {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 16px;
  min-height: 284px;
  padding: 16px;
  text-align: center;
  background: var(--color-surface-muted);
  border: 1px dashed var(--color-border-strong);
  border-radius: var(--radius-md);
}
.fields > div { min-width: 0; }
.preview { width: 100%; height: 180px; object-fit: contain; border-radius: var(--radius-sm); }
.file-name { max-width: 100%; overflow-wrap: anywhere; }
.image-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; }
.remove-image { color: var(--color-danger); }
.image-area.is-invalid { border-color: var(--color-danger); }
.image-area svg { color: var(--color-primary); }
footer { justify-content: flex-end; padding-top: 20px; margin-top: 20px; border-top: 1px solid var(--color-border); }
footer a { text-decoration: none; }
@media (max-width: 700px) {
  .card { padding: 16px; }
  h1 { font-size: 22px; }
  .form-control { min-height: 44px; font-size: 16px; }
  .success { padding: 12px 0; }
  .success h2 { font-size: 18px; }
  .confirmation dd { margin-top: 3px; }
  .confirmation .fields { gap: 18px; }
  .confirmation .details { gap: 12px; }
  .steps li { position: relative; }
  .steps li:not(:last-child)::before {
    content: '';
    position: absolute;
    top: 14px;
    left: calc(50% + 20px);
    width: calc(100% - 40px);
    border-top: 1px solid var(--color-border-strong);
  }
  .steps li.done::before { border-color: #86cfaa; }
  .steps { padding: 12px 0; align-items: start; }
  .steps li { flex: 1; flex-direction: column; text-align: center; font-size: 12px; gap: 6px; }
  .steps li:not(:last-child)::after { display: none; }
  .fields { grid-template-columns: minmax(0, 1fr); gap: 12px; }
  .image-area { min-height: 170px; }
}
@media (max-width: 480px) {
  .breadcrumb { font-size: 13px; gap: 6px; }
  .steps { margin: 16px 0 20px; }
  .image-area { padding: 12px; gap: 12px; }
  .image-actions { width: 100%; }
  footer .btn, .image-actions .btn { flex: 1; padding-inline: 8px; }
  .success a { width: 100%; }
}
</style>
