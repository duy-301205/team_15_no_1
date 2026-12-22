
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
const editing = ref(false)
const saving = ref(false)
const error = ref('')
const notice = ref('')

// Registration form
const newCode = ref('')
const newName = ref('')
const newMaxHours = ref(8)
const newDescription = ref('')

// Edit form
const editId = ref(null)
const editCode = ref('')
const editName = ref('')
const editMaxHours = ref(8)
const editDescription = ref('')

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

  if (number > data.pagination.total_pages && data.pagination.total_pages > 0) {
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

      notice.value = result.message
    }

    await refresh(number, signal)
  } catch (e) {
    if (signal.aborted) return

    if (e.status === 403) {
      await router.replace({ path: '/login', query: { reason: 'forbidden' } })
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

// Register a new device type.
async function createDeviceType() {
  if (creating.value) return

  const code = newCode.value.trim()
  const name = newName.value.trim()
  const maxHours = Number(newMaxHours.value)
  const description = newDescription.value

  if (!window.confirm([
    'Xác nhận đăng ký loại thiết bị?',
    '',
    `Mã loại: ${code}`,
    `Tên loại: ${name}`,
    `Số giờ mượn tối đa: ${maxHours}`,
    `Mô tả: ${description || 'Không có'}`,
  ].join('\n'))) {
    return
  }

  creating.value = true
  error.value = ''
  notice.value = ''

  try {
    const result = await deviceTypes.create({
      code,
      name,
      max_hours: maxHours,
      description,
    })

    newCode.value = ''
    newName.value = ''
    newMaxHours.value = 8
    newDescription.value = ''

    await load(1)

    notice.value = result.message || 'Đăng ký loại thiết bị thành công.'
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
  } finally {
    creating.value = false
  }
}

// Open the edit form and fetch the latest device type.
async function startEdit(item) {
  if (editing.value || saving.value || busy.value) return

  error.value = ''
  notice.value = ''
  editing.value = true
  editId.value = item.id

  try {
    const result = await deviceTypes.get(item.id)

    if (result.success !== true || !result.data) {
      throw new Error(result.message || 'Không thể lấy thông tin loại thiết bị.')
    }

    const data = result.data

    editId.value = data.id
    editCode.value = data.code || ''
    editName.value = data.name || ''
    editMaxHours.value = Number(data.max_hours)
    editDescription.value = data.description || ''
  } catch (e) {
    editing.value = false
    editId.value = null

    if (e.status === 403) {
      await router.replace({
        path: '/login',
        query: { reason: 'forbidden' },
      })
    } else if (e.status === 404) {
      error.value = e.message || 'Không tìm thấy loại thiết bị.'
      await load(page.value.page)
    } else {
      error.value = e.message || 'Không thể tải thông tin loại thiết bị.'
    }
  }
}

// Cancel editing.
function cancelEdit() {
  if (saving.value) return

  editing.value = false
  editId.value = null
  editCode.value = ''
  editName.value = ''
  editMaxHours.value = 8
  editDescription.value = ''
  error.value = ''
}

// Save edited device type.
async function updateDeviceType() {
  if (saving.value || editId.value === null) return

  const code = editCode.value.trim()
  const name = editName.value.trim()
  const maxHours = Number(editMaxHours.value)
  const description = editDescription.value

  // Confirm before updating.
  const confirmed = window.confirm([
    'Xác nhận cập nhật loại thiết bị?',
    '',
    `Mã loại: ${code}`,
    `Tên loại: ${name}`,
    `Số giờ mượn tối đa: ${maxHours}`,
    `Mô tả: ${description || 'Không có'}`,
  ].join('\n'))

  // Keep the edit form open if the user cancels.
  if (!confirmed) return

  saving.value = true
  error.value = ''
  notice.value = ''

  try {
    const result = await deviceTypes.update(editId.value, {
      code,
      name,
      max_hours: maxHours,
      description,
    })

    if (result.success !== true) {
      throw new Error(result.message || 'Không thể cập nhật loại thiết bị.')
    }

    editing.value = false
    editId.value = null

    await load(page.value.page)

    notice.value = result.message || 'Cập nhật loại thiết bị thành công.'
  } catch (e) {
    if (e.status === 403) {
      await router.replace({
        path: '/login',
        query: { reason: 'forbidden' },
      })
    } else if (e.status === 404) {
      error.value = e.message || 'Không tìm thấy loại thiết bị cần cập nhật.'
    } else if (e.status === 409) {
      error.value = e.message || 'Mã hoặc tên loại thiết bị đã tồn tại, hoặc mã không được phép thay đổi.'
    } else if (e.status === 422) {
      error.value = e.message || 'Thông tin loại thiết bị không hợp lệ.'
    } else {
      error.value = e.message || 'Không thể cập nhật loại thiết bị.'
    }
  } finally {
    saving.value = false
  }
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

      <section class="card" :aria-busy="busy || creating || saving">
        <div class="heading">
          <h1>Quản lý loại thiết bị</h1>
        </div>

        <!-- No6: Register device type -->
        <form class="create-form" @submit.prevent="createDeviceType">
          <h2>Đăng ký loại thiết bị</h2>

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
              :disabled="creating"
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
              :disabled="creating"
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
              :disabled="creating"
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
              :disabled="creating"
            ></textarea>
          </label>

          <button
            type="submit"
            class="btn btn-primary"
            :disabled="creating"
          >
            {{ creating ? 'Đang đăng ký...' : 'Đăng ký loại thiết bị' }}
          </button>
        </form>

        <!-- No7: Edit device type -->
        <form
          v-if="editing"
          class="edit-form"
          @submit.prevent="updateDeviceType"
        >
          <h2>Chỉnh sửa loại thiết bị</h2>

          <label>
            Mã loại
            <input
              v-model="editCode"
              class="form-control"
              type="text"
              maxlength="2"
              pattern="[A-Z]{2}"
              title="Nhập đúng 2 chữ cái in hoa."
              required
              :disabled="saving"
            />
          </label>

          <label>
            Tên loại thiết bị
            <input
              v-model="editName"
              class="form-control"
              type="text"
              maxlength="50"
              required
              :disabled="saving"
            />
          </label>

          <label>
            Số giờ mượn tối đa
            <input
              v-model.number="editMaxHours"
              class="form-control"
              type="number"
              min="1"
              max="168"
              step="1"
              required
              :disabled="saving"
            />
          </label>

          <label>
            Mô tả
            <textarea
              v-model="editDescription"
              class="form-control"
              maxlength="500"
              rows="3"
              :disabled="saving"
            ></textarea>
          </label>

          <div class="edit-actions">
            <button
              type="submit"
              class="btn btn-primary"
              :disabled="saving"
            >
              {{ saving ? 'Đang lưu...' : 'Lưu thay đổi' }}
            </button>

            <button
              type="button"
              class="btn btn-secondary"
              :disabled="saving"
              @click="cancelEdit"
            >
              Hủy
            </button>
          </div>
        </form>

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

        <p v-if="notice" role="status" class="alert alert-info">
          {{ notice }}
        </p>

        <p v-if="error" role="alert" class="alert alert-error">
          {{ error }}
        </p>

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
                <td class="actions">
                  <button
                    type="button"
                    class="action edit"
                    :disabled="busy || creating || editing || deleting"
                    @click="startEdit(item)"
                  >
                    Sửa
                  </button>

                  <button
                    type="button"
                    class="action delete"
                    :disabled="busy || creating || editing || deleting"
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
.edit-form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
  padding: 20px 0;
  border-bottom: 1px solid var(--color-border);
}

.create-form h2,
.edit-form h2 {
  grid-column: 1 / -1;
  margin: 0;
  font-size: 18px;
}

.create-form .form-control,
.edit-form .form-control {
  width: 100%;
  box-sizing: border-box;
}

.create-form button {
  justify-self: start;
}

.edit-actions {
  display: flex;
  align-items: center;
  gap: 10px;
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

.actions {
  white-space: nowrap;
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
  margin-right: 6px;
}

.action.edit {
  border-color: var(--color-border-strong);
  background: var(--color-surface-muted);
  color: var(--color-text);
}

.action:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.action.delete:enabled:hover {
  background: var(--color-danger);
  color: white;
}

.action.edit:enabled:hover {
  background: var(--color-border);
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

  .create-form,
  .edit-form {
    grid-template-columns: 1fr;
  }

  .create-form h2,
  .edit-form h2 {
    grid-column: auto;
  }

  .create-form label,
  .edit-form label,
  .search-form label {
    width: 100%;
  }

  .form-control {
    width: 100%;
    min-width: 0;
  }

  .pagination {
    justify-content: center;
  }
}
</style>
