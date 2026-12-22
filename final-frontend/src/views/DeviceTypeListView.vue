
<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppHeader from '@/components/AppHeader.vue'
import deviceTypes from '@/services/deviceTypeService'

const router = useRouter()
const keyword = ref('')
const size = ref(10)
const items = ref([])
const page = ref({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const busy = ref(false)
const deleting = ref(false)
const creating = ref(false)
const error = ref('')
const notice = ref('')

// Registration form
const newCode = ref('')
const newName = ref('')
const newMaxHours = ref(null)
const newDescription = ref('')

// Registration steps: form, review, complete
const createStep = ref('form')
const registeredType = ref(null)

let timer
let activeSearch

const firstRow = computed(
  () => (page.value.page - 1) * page.value.per_page + 1
)

const visiblePages = computed(() => {
  const { page: current, total_pages: total } = page.value
  const count = Math.min(5, total)
  const start = Math.max(1, Math.min(current - 2, total - count + 1))
  return Array.from({ length: count }, (_, i) => start + i)
})

async function refresh(number, signal) {
  const { data } = await deviceTypes.search({
    q: keyword.value.trim(),
    page: number,
    per_page: size.value,
  }, signal)

  if (signal.aborted) return

  if (number > data.pagination.total_pages) {
    return refresh(data.pagination.total_pages, signal)
  }

  items.value = data.items
  page.value = data.pagination
}

async function load(number, item = null) {
  if (deleting.value) return

  clearTimeout(timer)
  activeSearch?.abort()
  activeSearch = new AbortController()

  const { signal } = activeSearch
  deleting.value = Boolean(item)
  busy.value = true
  error.value = ''
  notice.value = ''

  try {
    if (item) {
      const result = await deviceTypes.remove(item.id)

      if (result.success !== true) {
        throw new Error(result.message || 'Không thể xóa loại thiết bị.')
      }

      notice.value = result.message || 'Xóa loại thiết bị thành công.'
    }

    await refresh(number, signal)
  } catch (e) {
    if (signal.aborted) return

    if (e.status === 403) {
      await router.replace({
        path: '/login',
        query: { reason: 'forbidden' },
      })
    } else if (e.status === 409) {
      error.value = e.message || 'Không thể xóa vì vẫn còn thiết bị thuộc loại này.'
    } else {
      error.value = e.message || 'Không thể tải danh sách loại thiết bị.'
    }
  } finally {
    if (!signal.aborted) {
      busy.value = false
      deleting.value = false
    }
  }
}

// Move from the input form to the read-only review screen.
function reviewDeviceType() {
  if (creating.value) return

  const code = newCode.value.trim()
  const name = newName.value.trim()
  const maxHours = Number(newMaxHours.value)
  const description = newDescription.value.trim()

  error.value = ''
  notice.value = ''

  if (!/^[A-Z]{2}$/.test(code)) {
    error.value = 'Mã loại thiết bị phải gồm đúng 2 chữ cái in hoa.'
    return
  }

  if (!name) {
    error.value = 'Tên loại thiết bị là bắt buộc.'
    return
  }

  if (name.length > 50) {
    error.value = 'Tên loại thiết bị không được vượt quá 50 ký tự.'
    return
  }

  if (
    newMaxHours.value === null ||
    newMaxHours.value === '' ||
    !Number.isInteger(maxHours) ||
    maxHours < 1 ||
    maxHours > 168
  ) {
    error.value = 'Số giờ mượn tối đa phải là số nguyên từ 1 đến 168.'
    return
  }

  if (description.length > 500) {
    error.value = 'Mô tả không được vượt quá 500 ký tự.'
    return
  }

  registeredType.value = {
    code,
    name,
    max_hours: maxHours,
    description,
  }

  createStep.value = 'review'
}

// Return to the form without clearing the entered information.
function editRegistration() {
  if (creating.value) return

  createStep.value = 'form'
  error.value = ''
}

// Submit registration only after explicit confirmation.
async function confirmRegistration() {
  if (creating.value || createStep.value !== 'review') return

  creating.value = true
  error.value = ''
  notice.value = ''

  try {
    const result = await deviceTypes.create({
      code: registeredType.value.code,
      name: registeredType.value.name,
      max_hours: registeredType.value.max_hours,
      description: registeredType.value.description,
    })

    if (result.success !== true) {
      throw new Error(result.message || 'Không thể đăng ký loại thiết bị.')
    }

    createStep.value = 'complete'

    // Refresh the list after successful registration.
    await load(1)
  } catch (e) {
    if (e.status === 403) {
      await router.replace({
        path: '/login',
        query: { reason: 'forbidden' },
      })
    } else if (e.status === 409) {
      error.value = e.message || 'Mã hoặc tên loại thiết bị đã tồn tại.'
    } else if (e.status === 422) {
      error.value = e.message || 'Thông tin loại thiết bị không hợp lệ.'
    } else {
      error.value = e.message || 'Không thể đăng ký loại thiết bị.'
    }

    // Keep the review data so the user can edit it.
    createStep.value = 'review'
  } finally {
    creating.value = false
  }
}

// Start another registration after completion.
function startNewRegistration() {
  newCode.value = ''
  newName.value = ''
  newMaxHours.value = null
  newDescription.value = ''
  registeredType.value = null
  createStep.value = 'form'
  error.value = ''
  notice.value = ''
}

function search() {
  load(1)
}

function reset() {
  keyword.value = ''
  search()
}

function remove(item) {
  const message = [
    'Bạn có chắc chắn muốn xóa loại thiết bị này?',
    '',
    `Mã loại: ${item.code}`,
    `Tên loại: ${item.name}`,
    `ID: ${item.id}`,
  ].join('\n')

  if (window.confirm(message)) {
    load(page.value.page, item)
  }
}

watch(keyword, () => {
  clearTimeout(timer)
  activeSearch?.abort()
  busy.value = true
  timer = setTimeout(search, 250)
}, { flush: 'sync' })

onMounted(search)

onBeforeUnmount(() => {
  clearTimeout(timer)
  activeSearch?.abort()
})
</script>

<template>
  <div class="page-shell">
    <AppHeader />

    <main class="page-main">
      <nav class="breadcrumb" aria-label="Điều hướng">
        <RouterLink to="/admin">Trang quản trị</RouterLink>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Quản lý loại thiết bị</span>
      </nav>

      <section class="card" :aria-busy="busy || creating">
        <div class="heading">
          <h1>Quản lý loại thiết bị</h1>
        </div>

        <!-- No6: Registration form -->
        <section v-if="createStep === 'form'" class="create-form">
          <h2>Đăng ký loại thiết bị</h2>

          <form @submit.prevent="reviewDeviceType">
            <label>
              Mã loại
              <input
                v-model="newCode"
                class="form-control"
                type="text"
                maxlength="2"
                pattern="[A-Z]{2}"
                placeholder="Ví dụ: TB"
                title="Nhập đúng 2 chữ cái in hoa."
                required
              />
            </label>

            <label>
              Tên loại thiết bị
              <input
                v-model="newName"
                class="form-control"
                type="text"
                maxlength="50"
                required
                placeholder="Nhập tên loại thiết bị"
              />
            </label>

            <label>
              Số giờ mượn tối đa
              <input
                v-model.number="newMaxHours"
                class="form-control"
                type="number"
                min="1"
                max="168"
                step="1"
                required
                placeholder="Nhập từ 1 đến 168"
              />
            </label>

            <label>
              Mô tả
              <textarea
                v-model="newDescription"
                class="form-control"
                maxlength="500"
                rows="3"
                placeholder="Mô tả loại thiết bị (không bắt buộc)"
              ></textarea>
            </label>

            <button
              type="submit"
              class="btn btn-primary"
            >
              Tiếp tục xác nhận
            </button>
          </form>
        </section>

        <!-- No6: Read-only registration review -->
        <section
          v-else-if="createStep === 'review'"
          class="registration-review"
          aria-labelledby="review-heading"
        >
          <h2 id="review-heading">Xác nhận thông tin đăng ký</h2>

          <p class="review-description">
            Vui lòng kiểm tra thông tin trước khi đăng ký.
          </p>

          <dl class="review-details">
            <div>
              <dt>Mã loại</dt>
              <dd>{{ registeredType.code }}</dd>
            </div>

            <div>
              <dt>Tên loại thiết bị</dt>
              <dd>{{ registeredType.name }}</dd>
            </div>

            <div>
              <dt>Số giờ mượn tối đa</dt>
              <dd>{{ registeredType.max_hours }} giờ</dd>
            </div>

            <div>
              <dt>Mô tả</dt>
              <dd>{{ registeredType.description || 'Không có' }}</dd>
            </div>
          </dl>

          <div class="review-actions">
            <button
              type="button"
              class="btn btn-secondary"
              :disabled="creating"
              @click="editRegistration"
            >
              Sửa lại
            </button>

            <button
              type="button"
              class="btn btn-primary"
              :disabled="creating"
              @click="confirmRegistration"
            >
              {{ creating ? 'Đang đăng ký...' : 'Xác nhận đăng ký' }}
            </button>
          </div>
        </section>

        <!-- No6: Registration completion screen -->
        <section
          v-else-if="createStep === 'complete'"
          class="registration-complete"
          aria-labelledby="complete-heading"
          role="status"
        >
          <h2 id="complete-heading">Đăng ký thành công!</h2>

          <p>
            Loại thiết bị
            <strong>{{ registeredType.name }}</strong>
            đã được đăng ký thành công.
          </p>

          <p>
            Mã loại: <strong>{{ registeredType.code }}</strong>
          </p>

          <button
            type="button"
            class="btn btn-primary"
            @click="startNewRegistration"
          >
            Đăng ký loại thiết bị khác
          </button>
        </section>

        <p v-if="notice" role="status" class="alert alert-info">
          {{ notice }}
        </p>

        <p v-if="error" role="alert" class="alert alert-error">
          {{ error }}
        </p>

        <!-- No5: Search device types -->
        <form class="search-form" @submit.prevent="search">
          <label class="keyword">
            Từ khóa
            <input
              v-model="keyword"
              class="form-control"
              type="search"
              maxlength="100"
              placeholder="Nhập mã hoặc tên loại thiết bị"
              :disabled="deleting"
            />
          </label>

          <button
            class="btn btn-primary"
            type="submit"
            :disabled="deleting"
          >
            Tìm kiếm
          </button>

          <button
            type="button"
            class="btn btn-secondary"
            :disabled="deleting"
            @click="reset"
          >
            Đặt lại
          </button>
        </form>

        <div class="toolbar">
          <strong aria-live="polite">
            Tổng số: {{ page.total }} loại thiết bị
          </strong>

          <label>
            Dòng / trang
            <select v-model.number="size" :disabled="busy" @change="load(1)">
              <option :value="10">10</option>
              <option :value="20">20</option>
            </select>
          </label>
        </div>

        <div class="scroll">
          <table>
            <thead>
              <tr>
                <th>STT</th>
                <th>Mã loại</th>
                <th>Tên loại</th>
                <th>Số giờ tối đa</th>
                <th>Mô tả</th>
                <th>Thao tác</th>
              </tr>
            </thead>

            <tbody>
              <tr v-for="(item, index) in items" :key="item.id">
                <td>{{ firstRow + index }}</td>
                <td><strong>{{ item.code }}</strong></td>
                <td>{{ item.name }}</td>
                <td>{{ item.max_hours }} giờ</td>
                <td>{{ item.description || '—' }}</td>
                <td>
                  <button
                    type="button"
                    class="action delete"
                    :disabled="busy || creating"
                    @click="remove(item)"
                  >
                    Xóa
                  </button>
                </td>
              </tr>

              <tr v-if="!items.length && !busy">
                <td colspan="6" class="empty">
                  Không tìm thấy loại thiết bị nào.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav v-if="items.length" class="pagination" aria-label="Phân trang">
          <span>
            Hiển thị {{ firstRow }}–{{ firstRow + items.length - 1 }}
            trong {{ page.total }} loại thiết bị
          </span>

          <div class="pages">
            <button
              :disabled="busy || page.page <= 1"
              @click="load(page.page - 1)"
            >
              ‹
            </button>

            <button
              v-for="n in visiblePages"
              :key="n"
              :disabled="busy || n === page.page"
              :aria-current="n === page.page ? 'page' : undefined"
              @click="load(n)"
            >
              {{ n }}
            </button>

            <button
              :disabled="busy || page.page >= page.total_pages"
              @click="load(page.page + 1)"
            >
              ›
            </button>
          </div>
        </nav>
      </section>
    </main>
  </div>
</template>

<style scoped>
.heading {
  margin-bottom: 20px;
}

h1 {
  margin: 0;
  font-size: 24px;
}

.create-form,
.registration-review,
.registration-complete {
  padding: 20px 0;
  border-bottom: 1px solid var(--color-border);
}

.create-form form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}

.create-form h2,
.registration-review h2,
.registration-complete h2 {
  margin: 0 0 16px;
  font-size: 18px;
}

.create-form h2 {
  grid-column: 1 / -1;
}

.create-form .form-control {
  width: 100%;
  box-sizing: border-box;
}

.create-form button {
  justify-self: start;
}

.registration-review {
  max-width: 700px;
}

.review-description {
  color: var(--color-text-secondary);
  margin-bottom: 18px;
}

.review-details {
  margin: 0 0 20px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  overflow: hidden;
}

.review-details > div {
  display: grid;
  grid-template-columns: minmax(150px, 1fr) 2fr;
  gap: 12px;
  padding: 12px 16px;
  border-bottom: 1px solid var(--color-border);
}

.review-details > div:last-child {
  border-bottom: 0;
}

.review-details dt {
  font-weight: 600;
  color: var(--color-text-secondary);
}

.review-details dd {
  margin: 0;
  overflow-wrap: anywhere;
}

.review-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.registration-complete {
  text-align: center;
  padding: 28px 16px;
}

.registration-complete h2 {
  color: var(--color-success, #16803c);
}

.registration-complete p {
  margin: 12px 0;
}

.search-form,
.toolbar,
.pagination,
.breadcrumb {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

.search-form {
  align-items: end;
  padding: 20px 0;
  border-bottom: 1px solid var(--color-border);
}

label {
  font-size: 14px;
  font-weight: 600;
}

.form-control {
  display: block;
  margin-top: 6px;
  min-width: 240px;
}

.keyword {
  flex: 1 1 240px;
}

.toolbar {
  justify-content: space-between;
  margin: 20px 0 12px;
}

.toolbar select {
  margin-left: 6px;
  padding: 6px;
  border: 1px solid var(--color-border-strong);
  border-radius: 6px;
}

.scroll {
  overflow-x: auto;
  border: 1px solid var(--color-border);
  border-radius: 10px;
}

table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
  font-size: 14px;
}

th,
td {
  padding: 14px;
  border-bottom: 1px solid var(--color-border);
}

th {
  background: var(--color-surface-muted);
  color: var(--color-text-secondary);
  white-space: nowrap;
}

td:nth-child(5) {
  min-width: 180px;
  overflow-wrap: anywhere;
}

.action {
  min-height: 38px;
  padding: 0 12px;
  border: 1px solid var(--color-danger-border);
  border-radius: var(--radius-sm);
  background: var(--color-danger-bg);
  color: var(--color-danger);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}

.action:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.action:enabled:hover {
  background: var(--color-danger);
  color: white;
}

.empty {
  padding: 36px 16px;
  text-align: center;
}

.breadcrumb {
  gap: 8px;
  font-size: 14px;
  color: var(--color-text-secondary);
}

.breadcrumb a {
  color: inherit;
}

.pagination {
  justify-content: space-between;
  margin-top: 16px;
  font-size: 14px;
}

.pages {
  display: flex;
  gap: 4px;
}

.pages button {
  min-width: 36px;
  min-height: 36px;
  border: 1px solid var(--color-border-strong);
  border-radius: 6px;
  background: white;
  cursor: pointer;
}

.pages button:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

@media (max-width: 600px) {
  .card {
    padding: 14px;
  }

  .create-form form {
    grid-template-columns: 1fr;
  }

  .create-form h2 {
    grid-column: auto;
  }

  .create-form label,
  .search-form label {
    width: 100%;
  }

  .form-control {
    width: 100%;
    min-width: 0;
  }

  .review-details > div {
    grid-template-columns: 1fr;
    gap: 6px;
  }

  .pagination {
    justify-content: center;
  }
}
</style>
