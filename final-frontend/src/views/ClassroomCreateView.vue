<script setup>
import { onBeforeUnmount, reactive, ref } from 'vue'
import AppHeader from '@/components/AppHeader.vue'

const room = reactive({ name: '', building: '', description: '' })
const buildings = ['A5', 'T3', 'T4', 'T5']
const steps = ['Nhập thông tin', 'Xác nhận', 'Hoàn tất']

const avatarInput = ref(null)
const avatar = ref(null)
const previewUrl = ref('')
const imageError = ref('')

function clearImage() {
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
        <strong aria-current="page">Đăng ký</strong>
      </nav>

      <section class="card" aria-labelledby="create-title">
        <h1 id="create-title">Đăng ký phòng học</h1>
        <ol class="steps" aria-label="Tiến trình đăng ký">
          <li v-for="(label, index) in steps" :key="label" :aria-current="index === 0 ? 'step' : undefined">
            <span>{{ index + 1 }}</span>{{ label }}
          </li>
        </ol>

        <form @submit.prevent>
          <div class="fields">
            <div class="details">
              <div>
                <label class="form-label" for="room-name">Tên phòng học <span>*</span></label>
                <input id="room-name" v-model="room.name" class="form-control" required
                  maxlength="100" placeholder="Ví dụ: Phòng thực hành 12" />
              </div>
              <div>
                <label class="form-label" for="building">Tòa nhà <span>*</span></label>
                <select id="building" v-model="room.building" class="form-control" required>
                  <option value="" disabled>Chọn tòa nhà</option>
                  <option v-for="building in buildings" :key="building">{{ building }}</option>
                </select>
              </div>
              <div>
                <label class="form-label" for="description">Mô tả chi tiết <span>*</span></label>
                <textarea id="description" v-model="room.description" class="form-control" required
                  maxlength="1000" placeholder="Số chỗ ngồi, trang thiết bị trong phòng…"
                  aria-describedby="description-count"></textarea>
                <div id="description-count">{{ room.description.length }}/1000</div>
              </div>
            </div>

            <div>
              <div class="form-label" id="avatar-label">Ảnh đại diện <span>*</span></div>
              <div class="image-area" role="group" aria-labelledby="avatar-label">
                <input id="avatar" ref="avatarInput" type="file" hidden
                  accept=".jpg,.jpeg,.png,.gif" @change="selectImage" />
                <img v-if="previewUrl" :key="previewUrl" :src="previewUrl" class="preview"
                  alt="Ảnh phòng học đã chọn" @error="handlePreviewError" />
                <svg v-else width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                  stroke-width="1.5" stroke-linejoin="round" aria-hidden="true">
                  <rect x="3" y="3" width="18" height="18" rx="3" />
                  <circle cx="8.5" cy="8.5" r="1.75" />
                  <path d="m3 17 5-4 3 2 5-6 5 6" />
                </svg>
                <small v-if="avatar" class="file-name" role="status">{{ avatar.name }}</small>
                <p v-if="imageError" class="form-error" role="alert">{{ imageError }}</p>
                <div class="image-actions">
                  <button class="btn btn-secondary" type="button" @click="avatarInput.click()">
                    {{ avatar ? 'Đổi ảnh' : 'Chọn ảnh' }}
                  </button>
                  <button v-if="avatar" class="btn btn-secondary remove-image" type="button"
                    @click="clearImage">Bỏ ảnh</button>
                </div>
                <small>JPG, JPEG, PNG hoặc GIF · Tối đa 2 MB</small>
              </div>
            </div>
          </div>
          <footer>
            <RouterLink class="btn btn-secondary" :to="{ name: 'classrooms-search' }">Hủy</RouterLink>
            <button class="btn btn-primary" type="submit" disabled>Xác nhận</button>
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
.fields { display: grid; grid-template-columns: 3fr 2fr; gap: 32px; }
.details { display: grid; gap: 18px; }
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
.image-area svg { color: var(--color-primary); }
footer { justify-content: flex-end; padding-top: 20px; margin-top: 20px; border-top: 1px solid var(--color-border); }
footer a { text-decoration: none; }
@media (max-width: 700px) {
  .card { padding: 16px; }
  .steps { padding: 12px 0; align-items: start; }
  .steps li { flex: 1; flex-direction: column; text-align: center; font-size: 12px; gap: 6px; }
  .steps li:not(:last-child)::after { display: none; }
  .fields { grid-template-columns: 1fr; gap: 12px; }
  .image-area { min-height: 170px; }
}
</style>
