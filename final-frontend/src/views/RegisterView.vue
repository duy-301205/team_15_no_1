<script setup>
import { computed, onBeforeUnmount, reactive, ref } from 'vue'
import { api } from '@/services/api'

const steps = ['Nhập thông tin', 'Xác nhận', 'Hoàn tất']

const values = reactive({
  email: '',
  password: '',
  confirmation: '',
  name: '',
  introduction: '',
})

const avatarInput = ref(null)
const avatar = ref(null)
const previewUrl = ref('')
const imageError = ref('')

const showPassword = ref(false)
const showConfirmation = ref(false)
const step = ref('input')
const busy = ref(false)
const errors = ref({})
const notice = ref('')
const completedEmail = ref('')

const currentStepIndex = computed(() => {
  if (step.value === 'done') return 2
  return step.value === 'review' ? 1 : 0
})

const avatarError = computed(() => imageError.value || errors.value.avatar || '')

const reviewItems = computed(() => [
  { key: 'email', label: 'Email', value: values.email },
  { key: 'password', label: 'Mật khẩu', value: '••••••••' },
  { key: 'confirmation', label: 'Nhập lại mật khẩu', value: '••••••••' },
  { key: 'name', label: 'Tên hiển thị', value: values.name },
  {
    key: 'introduction',
    label: 'Tự giới thiệu',
    value: values.introduction.trim() || 'Không có',
    muted: !values.introduction.trim(),
  },
])

function clearError(field) {
  if (errors.value[field]) {
    delete errors.value[field]
  }
  notice.value = ''
}

function clearAvatar() {
  clearError('avatar')
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
  }
  previewUrl.value = ''
  avatar.value = null
  imageError.value = ''
}

function selectAvatar(event) {
  const file = event.target.files[0]
  if (!file) return
  event.target.value = ''
  clearAvatar()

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
  clearAvatar()
  imageError.value = 'Không thể đọc ảnh. Hãy chọn ảnh khác.'
}

async function submit() {
  if (busy.value || step.value === 'done') return
  if (imageError.value) return

  const confirming = step.value === 'review'
  const body = new FormData()
  for (const [key, value] of Object.entries(values)) {
    body.set(key, value)
  }
  if (avatar.value) {
    body.set('avatar', avatar.value)
  }

  errors.value = {}
  notice.value = ''
  busy.value = true
  try {
    const result = await api.post('/app/controller/registration.php', body, {
      params: { action: confirming ? 'register' : 'validate' },
    })
    if (confirming) {
      completedEmail.value = result.data.email
      values.password = ''
      values.confirmation = ''
      clearAvatar()
      step.value = 'done'
    } else {
      step.value = 'review'
    }
  } catch (error) {
    errors.value = error.errors ?? {}
    if (Object.keys(errors.value).length) {
      step.value = 'input'
    }
    notice.value = error.message
  } finally {
    busy.value = false
  }
}

onBeforeUnmount(clearAvatar)
</script>

<template>
  <div class="auth-page">
    <main class="auth-container">
      <div class="auth-brand">
        <span class="auth-badge">No1</span>
        <p class="auth-system-name">Hệ thống quản lý mượn và trả thiết bị</p>
      </div>

      <section class="card auth-card" aria-labelledby="registration-title">
        <div class="auth-card-head">
          <h1 id="registration-title" class="card-title">Đăng ký tài khoản</h1>
          <p class="card-subtitle">Tạo tài khoản mới để sử dụng hệ thống quản lý thiết bị.</p>
        </div>

        <ol class="steps" aria-label="Tiến trình đăng ký">
          <li
            v-for="(label, index) in steps"
            :key="label"
            :class="{ done: step === 'done' || index < currentStepIndex }"
            :aria-current="index === currentStepIndex ? 'step' : undefined"
          >
            <span aria-hidden="true">{{ step === 'done' || index < currentStepIndex ? '✓' : index + 1 }}</span>
            {{ label }}
          </li>
        </ol>

        <section v-if="step === 'done'" class="success" role="status" aria-labelledby="success-title">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="m5 12 4 4L19 6" />
          </svg>
          <h2 id="success-title">Đăng ký thành công</h2>
          <p>
            Email kích hoạt đã được gửi tới <strong>{{ completedEmail }}</strong>.
            Vui lòng bấm vào liên kết trong email trong vòng 24 giờ để kích hoạt tài khoản.
          </p>
          <RouterLink class="btn btn-primary" :to="{ name: 'login' }">
            Đến trang đăng nhập
          </RouterLink>
        </section>

        <form v-else novalidate :aria-busy="busy" @submit.prevent="submit">
          <p v-if="notice" class="alert alert-error" role="alert">{{ notice }}</p>

          <fieldset class="registration-fields" :disabled="busy">
            <div v-show="step === 'input'">
              <div class="form-group">
                <label class="form-label" for="email">
                  Email <span class="required">*</span>
                </label>
                <input
                  id="email"
                  v-model="values.email"
                  type="email"
                  class="form-control"
                  :class="{ 'is-invalid': Boolean(errors.email) }"
                  autocomplete="email"
                  placeholder="Ví dụ: giaovien@example.com"
                  :aria-invalid="Boolean(errors.email)"
                  :aria-describedby="errors.email ? 'email-error' : undefined"
                  @input="clearError('email')"
                />
                <p v-if="errors.email" id="email-error" class="form-error" role="alert">
                  {{ errors.email }}
                </p>
              </div>

              <div class="form-row">
                <div class="form-group">
                  <label class="form-label" for="password">
                    Mật khẩu <span class="required">*</span>
                  </label>
                  <div class="password-field">
                    <input
                      id="password"
                      v-model="values.password"
                      :type="showPassword ? 'text' : 'password'"
                      class="form-control password-input"
                      :class="{ 'is-invalid': Boolean(errors.password) }"
                      autocomplete="new-password"
                      placeholder="8–32 ký tự, gồm chữ và số"
                      :aria-invalid="Boolean(errors.password)"
                      :aria-describedby="errors.password ? 'password-error' : undefined"
                      @input="clearError('password')"
                    />
                    <button
                      type="button"
                      class="password-toggle"
                      :aria-label="showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'"
                      :aria-pressed="showPassword"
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
                  <p v-if="errors.password" id="password-error" class="form-error" role="alert">
                    {{ errors.password }}
                  </p>
                </div>

                <div class="form-group">
                  <label class="form-label" for="confirmation">
                    Nhập lại mật khẩu <span class="required">*</span>
                  </label>
                  <div class="password-field">
                    <input
                      id="confirmation"
                      v-model="values.confirmation"
                      :type="showConfirmation ? 'text' : 'password'"
                      class="form-control password-input"
                      :class="{ 'is-invalid': Boolean(errors.confirmation) }"
                      autocomplete="new-password"
                      placeholder="Nhập lại mật khẩu"
                      :aria-invalid="Boolean(errors.confirmation)"
                      :aria-describedby="errors.confirmation ? 'confirmation-error' : undefined"
                      @input="clearError('confirmation')"
                    />
                    <button
                      type="button"
                      class="password-toggle"
                      :aria-label="showConfirmation ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'"
                      :aria-pressed="showConfirmation"
                      @click="showConfirmation = !showConfirmation"
                    >
                      <svg
                        v-if="!showConfirmation"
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
                  <p v-if="errors.confirmation" id="confirmation-error" class="form-error" role="alert">
                    {{ errors.confirmation }}
                  </p>
                </div>
              </div>

              <div class="form-group">
                <label class="form-label" for="name">
                  Tên hiển thị <span class="required">*</span>
                </label>
                <input
                  id="name"
                  v-model="values.name"
                  type="text"
                  class="form-control"
                  :class="{ 'is-invalid': Boolean(errors.name) }"
                  autocomplete="name"
                  placeholder="Nhập họ tên hoặc tên hiển thị"
                  :aria-invalid="Boolean(errors.name)"
                  :aria-describedby="errors.name ? 'name-error' : undefined"
                  @input="clearError('name')"
                />
                <p v-if="errors.name" id="name-error" class="form-error" role="alert">
                  {{ errors.name }}
                </p>
              </div>

              <div class="form-group">
                <div id="avatar-label" class="form-label">Avatar</div>
                <div class="avatar-picker" :class="{ 'is-invalid': Boolean(avatarError) }" role="group" aria-labelledby="avatar-label">
                  <input
                    id="avatar"
                    ref="avatarInput"
                    type="file"
                    hidden
                    accept=".jpg,.jpeg,.png,.gif"
                    @change="selectAvatar"
                  />
                  <div class="avatar-thumb">
                    <img
                      v-if="previewUrl"
                      :key="previewUrl"
                      :src="previewUrl"
                      alt="Ảnh đại diện đã chọn"
                      @error="handlePreviewError"
                    />
                    <svg
                      v-else
                      viewBox="0 0 24 24"
                      width="28"
                      height="28"
                      fill="none"
                      stroke="currentColor"
                      stroke-width="1.6"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      aria-hidden="true"
                    >
                      <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                      <circle cx="12" cy="7" r="4" />
                    </svg>
                  </div>
                  <div class="avatar-meta">
                    <div class="avatar-actions">
                      <button
                        type="button"
                        class="btn btn-secondary btn-sm"
                        :aria-invalid="Boolean(avatarError)"
                        :aria-describedby="avatarError ? 'avatar-error' : undefined"
                        @click="avatarInput.click()"
                      >
                        {{ avatar ? 'Đổi ảnh' : 'Chọn ảnh' }}
                      </button>
                      <button
                        v-if="avatar"
                        type="button"
                        class="btn btn-secondary btn-sm remove-image"
                        @click="clearAvatar"
                      >
                        Bỏ ảnh
                      </button>
                    </div>
                    <small v-if="avatar" class="file-name" role="status">{{ avatar.name }}</small>
                    <small v-else class="avatar-hint">JPG, JPEG, PNG hoặc GIF · Tối đa 2 MB (không bắt buộc)</small>
                  </div>
                </div>
                <p v-if="avatarError" id="avatar-error" class="form-error" role="alert">
                  {{ avatarError }}
                </p>
              </div>

              <div class="form-group">
                <label class="form-label" for="introduction">Tự giới thiệu</label>
                <textarea
                  id="introduction"
                  v-model="values.introduction"
                  class="form-control textarea-control"
                  :class="{ 'is-invalid': Boolean(errors.introduction) }"
                  placeholder="Giới thiệu ngắn gọn về bản thân hoặc bộ môn công tác..."
                  :aria-invalid="Boolean(errors.introduction)"
                  :aria-describedby="errors.introduction ? 'introduction-error intro-count' : 'intro-count'"
                  @input="clearError('introduction')"
                />
                <div class="textarea-footer">
                  <p v-if="errors.introduction" id="introduction-error" class="form-error" role="alert">
                    {{ errors.introduction }}
                  </p>
                  <div id="intro-count" class="char-count">{{ Array.from(values.introduction).length }}/1000</div>
                </div>
              </div>
            </div>

            <div v-if="step === 'review'" class="review-box">
              <h2 class="review-heading">Xác nhận thông tin đăng ký</h2>
              <div class="review-avatar">
                <div class="avatar-thumb">
                  <img v-if="previewUrl" :src="previewUrl" alt="Ảnh đại diện đã chọn" />
                  <svg
                    v-else
                    viewBox="0 0 24 24"
                    width="28"
                    height="28"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                  >
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                    <circle cx="12" cy="7" r="4" />
                  </svg>
                </div>
                <div>
                  <div class="review-label">Avatar</div>
                  <div class="review-value" :class="{ muted: !avatar }">
                    {{ avatar ? avatar.name : 'Không có' }}
                  </div>
                </div>
              </div>

              <dl class="review-list">
                <div v-for="item in reviewItems" :key="item.key" class="review-item">
                  <dt class="review-label">{{ item.label }}</dt>
                  <dd class="review-value" :class="{ muted: item.muted }">{{ item.value }}</dd>
                </div>
              </dl>
            </div>

            <div class="registration-actions">
              <button
                v-if="step === 'review'"
                type="button"
                class="btn btn-secondary"
                @click="step = 'input'; notice = ''"
              >
                Sửa lại
              </button>
              <button type="submit" class="btn btn-primary btn-submit">
                <template v-if="busy">
                  {{ step === 'input' ? 'Đang kiểm tra...' : 'Đang đăng ký...' }}
                </template>
                <template v-else>
                  {{ step === 'input' ? 'Xác nhận' : 'Đăng ký' }}
                </template>
              </button>
            </div>

            <p class="auth-switch">
              Đã có tài khoản? <RouterLink :to="{ name: 'login' }">Đăng nhập</RouterLink>
            </p>
          </fieldset>
        </form>
      </section>
    </main>
  </div>
</template>

<style scoped>
.auth-card-head {
  margin-bottom: var(--space-4);
}

.steps {
  display: flex;
  align-items: center;
  list-style: none;
  padding: 12px 16px;
  margin: 0 0 var(--space-5);
  background: var(--color-surface-muted);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}

.steps li {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: var(--color-text-secondary);
  white-space: nowrap;
}

.steps li:not(:last-child) {
  flex: 1;
}

.steps li:not(:last-child)::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--color-border-strong);
  margin: 0 12px 0 8px;
}

.steps span {
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: var(--color-border);
  font-size: 12px;
  font-weight: 600;
  flex-shrink: 0;
}

.steps [aria-current] {
  color: var(--color-primary-hover);
  font-weight: 600;
}

.steps [aria-current] span {
  color: #ffffff;
  background: var(--color-primary);
}

.steps .done span {
  background: #dcfce7;
  color: #15803d;
  font-weight: 700;
}

.steps .done:not(:last-child)::after {
  background: #86efac;
}

.registration-fields {
  border: 0;
  margin: 0;
  padding: 0;
  min-width: 0;
}

.required {
  color: var(--color-danger);
}

.form-row {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-3);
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

.avatar-picker {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-3);
  background: var(--color-surface-muted);
  border: 1px dashed var(--color-border-strong);
  border-radius: var(--radius-md);
}

.avatar-picker.is-invalid {
  border-color: var(--color-danger);
}

.avatar-thumb {
  width: 56px;
  height: 56px;
  border-radius: 50%;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  display: grid;
  place-items: center;
  overflow: hidden;
  flex-shrink: 0;
  color: var(--color-text-muted);
}

.avatar-thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.avatar-meta {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: var(--space-1);
}

.avatar-actions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.btn-sm {
  height: 32px;
  padding: 0 var(--space-3);
  font-size: 13px;
}

.remove-image {
  color: var(--color-danger);
}

.file-name,
.avatar-hint {
  font-size: 12px;
  color: var(--color-text-muted);
  overflow-wrap: anywhere;
}

.textarea-control {
  height: 96px;
  min-height: 80px;
  resize: vertical;
  padding: var(--space-2) var(--space-3);
}

.form-error {
  margin: var(--space-1) 0 0;
}

.textarea-footer {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-2);
  margin-top: var(--space-1);
}

.char-count {
  margin-left: auto;
  font-size: 12px;
  color: var(--color-text-muted);
}

.review-box {
  background: var(--color-surface-muted);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: var(--space-4);
  margin-bottom: var(--space-4);
}

.review-heading {
  margin: 0 0 var(--space-3);
  font-size: 15px;
  font-weight: 700;
  color: var(--color-text);
}

.review-avatar {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding-bottom: var(--space-3);
  margin-bottom: var(--space-3);
  border-bottom: 1px solid var(--color-border);
}

.review-list {
  margin: 0;
  display: grid;
  gap: var(--space-3);
}

.review-item {
  min-width: 0;
}

.review-label {
  font-size: 12.5px;
  font-weight: 600;
  color: var(--color-text-secondary);
}

.review-value {
  margin: 2px 0 0;
  font-size: 14px;
  color: var(--color-text);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.review-value.muted {
  color: var(--color-text-muted);
  font-style: italic;
}

.registration-actions {
  display: flex;
  gap: var(--space-3);
  margin-top: var(--space-5);
}

.btn-submit {
  flex: 1;
}

.auth-switch {
  margin: var(--space-4) 0 0;
  color: var(--color-text-muted);
  text-align: center;
}

.auth-switch a {
  font-weight: 600;
  text-underline-offset: 0.18em;
}

.success {
  text-align: center;
  padding: var(--space-4) 0 var(--space-2);
}

.success svg {
  width: 60px;
  height: 60px;
  padding: 13px;
  border-radius: 50%;
  background: #dcfce7;
  fill: none;
  stroke: #15803d;
  stroke-width: 2.5;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.success h2 {
  font-size: 18px;
  margin: var(--space-3) 0 var(--space-2);
  color: var(--color-text);
}

.success p {
  color: var(--color-text-secondary);
  margin: 0 0 var(--space-5);
  overflow-wrap: anywhere;
}

.success a {
  text-decoration: none;
}

@media (max-width: 560px) {
  .form-row {
    grid-template-columns: minmax(0, 1fr);
    gap: 0;
  }

  .steps {
    padding: 10px 8px;
  }

  .steps li {
    flex: 1;
    flex-direction: column;
    text-align: center;
    font-size: 12px;
    gap: 4px;
    position: relative;
  }

  .steps li:not(:last-child)::after {
    display: none;
  }

  .steps li:not(:last-child)::before {
    content: '';
    position: absolute;
    top: 12px;
    left: calc(50% + 16px);
    width: calc(100% - 32px);
    border-top: 1px solid var(--color-border-strong);
  }

  .steps li.done::before {
    border-color: #86efac;
  }
}
</style>
