<script setup>
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import AppHeader from '@/components/AppHeader.vue'
import { api, API_BASE_URL } from '@/services/api'

const endpoint = '/app/controller/users.php'
const statusLabels = ['Chưa kích hoạt', 'Hoạt động', 'Bị khóa']
const filters = reactive({ status: '', q: '', resetOnly: false })
const applied = ref({ ...filters })
const perPage = ref(10)
const pagination = ref({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const users = ref([])
const busy = ref(false)
const error = ref('')
const notice = ref('')
let searchTimer
let activeSearch

async function refresh(page, signal) {
  const { data } = await api.get(endpoint, {
    params: {
      status: applied.value.status,
      q: applied.value.q.trim(),
      reset_requested: applied.value.resetOnly ? 1 : '',
      page,
      per_page: perPage.value,
    },
    signal,
  })
  if (signal?.aborted) return
  if (page > data.pagination.total_pages) {
    return refresh(data.pagination.total_pages, signal)
  }
  users.value = data.items
  pagination.value = data.pagination
}

async function load(page = 1) {
  clearTimeout(searchTimer)
  activeSearch?.abort()
  activeSearch = new AbortController()
  const { signal } = activeSearch
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await refresh(page, signal)
  } catch (failure) {
    if (signal.aborted) return
    error.value = failure.message
  } finally {
    if (!signal.aborted) {
      busy.value = false
    }
  }
}

function search() {
  applied.value = { ...filters }
  load(1)
}

watch(() => filters.q, () => {
  clearTimeout(searchTimer)
  activeSearch?.abort()
  busy.value = true
  searchTimer = setTimeout(search, 250)
}, { flush: 'sync' })

const pendingAction = ref(null)

function requestAction(action, user) {
  if (busy.value) return
  const meta = {
    lock: {
      title: 'Xác nhận khóa tài khoản',
      message: `Bạn có chắc chắn muốn khóa tài khoản ${user.email}?`,
      confirmLabel: 'Khóa tài khoản',
      danger: true,
    },
    unlock: {
      title: 'Xác nhận mở khóa tài khoản',
      message: `Mở khóa tài khoản ${user.email}?`,
      confirmLabel: 'Mở khóa',
      danger: false,
    },
    delete: {
      title: 'Xác nhận xóa tài khoản',
      message: `Bạn có chắc chắn muốn xóa tài khoản ${user.email}?`,
      confirmLabel: 'Xóa tài khoản',
      danger: true,
    },
    'reset-password': {
      title: 'Xác nhận cấp lại mật khẩu',
      message: `Cấp lại mật khẩu cho ${user.email}? Mật khẩu mới sẽ được gửi qua email.`,
      confirmLabel: 'Cấp lại mật khẩu',
      danger: false,
    },
  }
  pendingAction.value = { action, user, ...meta[action] }
}

function closeConfirm() {
  if (busy.value) return
  pendingAction.value = null
}

function handleWindowKeydown(event) {
  if (event.key === 'Escape' && pendingAction.value) {
    closeConfirm()
  }
}

async function confirmAction() {
  if (busy.value || !pendingAction.value) return
  const { action, user } = pendingAction.value
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const result = action === 'delete'
      ? await api.del(endpoint, undefined, { params: { id: user.id } })
      : await api.post(endpoint, {}, { params: { id: user.id, action } })
    pendingAction.value = null
    notice.value = result.message
    await refresh(pagination.value.page)
  } catch (failure) {
    pendingAction.value = null
    error.value = failure.message
  } finally {
    busy.value = false
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleWindowKeydown)
  load()
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleWindowKeydown)
  clearTimeout(searchTimer)
  activeSearch?.abort()
})
</script>

<template>
  <div class="page-shell">
    <AppHeader />
    <main class="page-main">
      <nav class="breadcrumb" aria-label="Đường dẫn">
        <RouterLink :to="{ name: 'admin-home' }">Trang chủ</RouterLink>
        <span aria-hidden="true">/</span>
        <strong aria-current="page">Quản lý user</strong>
      </nav>

      <section class="card" aria-labelledby="user-management-heading">
        <div class="card-header">
          <div>
            <h1 id="user-management-heading" class="card-title">Quản lý user</h1>
            <p class="card-subtitle">Tìm kiếm, khóa/mở khóa, xóa và cấp lại mật khẩu tài khoản giáo viên.</p>
          </div>
          <RouterLink :to="{ name: 'admin-home' }" class="btn btn-secondary back-home-btn">
            Trang chủ Admin
          </RouterLink>
        </div>

        <form @submit.prevent="search">
          <div class="user-filters">
            <div class="form-group">
              <label class="form-label" for="user-status">Trạng thái</label>
              <select id="user-status" v-model="filters.status" class="form-control" @change="search">
                <option value="">Tất cả</option>
                <option v-for="(label, status) in statusLabels" :key="status" :value="status">{{ label }}</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="user-keyword">Từ khóa</label>
              <input id="user-keyword" v-model="filters.q" type="search" class="form-control" placeholder="Email hoặc tên hiển thị" />
            </div>
            <label class="reset-filter">
              <input v-model="filters.resetOnly" type="checkbox" @change="search" />
              Yêu cầu reset
            </label>
            <button class="btn btn-primary" type="submit">Tìm kiếm</button>
          </div>
        </form>

        <p v-if="error" class="alert alert-error" role="alert">{{ error }}</p>
        <p v-if="notice" class="alert alert-info" role="status">{{ notice }}</p>
        <div class="user-toolbar">
          <p class="user-count" aria-live="polite">Số user tìm thấy: {{ pagination.total }}</p>
          <label class="user-page-size" for="user-page-size">
            Dòng / trang
            <select id="user-page-size" v-model.number="perPage" class="form-control" :disabled="busy" @change="load(1)">
              <option :value="10">10</option>
              <option :value="20">20</option>
            </select>
          </label>
        </div>

        <div class="user-table-wrap" :aria-busy="busy">
          <table class="user-table">
            <thead>
              <tr>
                <th scope="col">STT</th>
                <th scope="col">Avatar</th>
                <th scope="col">Email</th>
                <th scope="col">Tên hiển thị</th>
                <th scope="col">Trạng thái</th>
                <th scope="col">Ngày đăng ký</th>
                <th scope="col">Thao tác</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(user, index) in users" :key="user.id">
                <td>{{ (pagination.page - 1) * pagination.per_page + index + 1 }}</td>
                <td>
                  <img v-if="user.avatar" :src="API_BASE_URL + '/web/avatar/' + encodeURIComponent(user.avatar)"
                    :alt="'Avatar của ' + user.name" class="user-avatar" />
                  <span v-else aria-label="Không có avatar">—</span>
                </td>
                <td>{{ user.email }}</td>
                <td>{{ user.name }}</td>
                <td>
                  <span class="status-badge" :class="'status-' + user.status">
                    {{ statusLabels[user.status] }}
                  </span>
                </td>
                <td class="user-date">{{ user.created.slice(0, 16) }}</td>
                <td>
                  <div class="user-actions">
                    <button v-if="user.reset_requested === 1" class="btn btn-secondary" type="button"
                      :disabled="busy" @click="requestAction('reset-password', user)">Reset mật khẩu</button>
                    <button v-if="user.status === 1" class="btn btn-secondary" type="button"
                      :disabled="busy" @click="requestAction('lock', user)">Khóa</button>
                    <button v-else-if="user.status === 2" class="btn btn-secondary" type="button"
                      :disabled="busy" @click="requestAction('unlock', user)">Mở khóa</button>
                    <button class="btn btn-secondary btn-delete" type="button" :disabled="busy"
                      @click="requestAction('delete', user)">Xóa</button>
                  </div>
                </td>
              </tr>
              <tr v-if="!users.length">
                <td colspan="7">{{ busy ? 'Đang tải…' : 'Không tìm thấy user.' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav class="user-pagination" aria-label="Phân trang user">
          <button class="btn btn-secondary" type="button" :disabled="busy || pagination.page <= 1"
            @click="load(pagination.page - 1)">Trước</button>
          <span>Trang {{ pagination.page }} / {{ pagination.total_pages }}</span>
          <button class="btn btn-secondary" type="button" :disabled="busy || pagination.page >= pagination.total_pages"
            @click="load(pagination.page + 1)">Sau</button>
        </nav>
      </section>
    </main>

    <div
      v-if="pendingAction"
      class="confirm-backdrop"
      role="presentation"
      @click.self="closeConfirm"
    >
      <div
        class="confirm-dialog card"
        role="dialog"
        aria-modal="true"
        aria-labelledby="confirm-dialog-title"
        aria-describedby="confirm-dialog-desc"
      >
        <div class="confirm-head">
          <h2 id="confirm-dialog-title" class="confirm-title">{{ pendingAction.title }}</h2>
          <button
            type="button"
            class="confirm-close"
            aria-label="Đóng hộp thoại"
            :disabled="busy"
            @click="closeConfirm"
          >
            ×
          </button>
        </div>
        <p id="confirm-dialog-desc" class="confirm-desc">{{ pendingAction.message }}</p>
        <div class="confirm-actions">
          <button type="button" class="btn btn-secondary" :disabled="busy" @click="closeConfirm">
            Hủy
          </button>
          <button
            type="button"
            class="btn"
            :class="pendingAction.danger ? 'btn-danger' : 'btn-primary'"
            :disabled="busy"
            @click="confirmAction"
          >
            {{ busy ? 'Đang xử lý…' : pendingAction.confirmLabel }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.breadcrumb {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  font-size: 14px;
  margin-bottom: var(--space-4);
}

.breadcrumb span {
  color: var(--color-text-muted);
}

.back-home-btn {
  text-decoration: none;
  white-space: nowrap;
}

.user-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--space-3);
  min-width: 0;
  margin: 0 0 var(--space-4);
  padding: 0 0 var(--space-4);
  border: 0;
  border-bottom: 1px solid var(--color-border);
}

.user-filters .form-group {
  margin-bottom: 0;
  flex: 1 1 200px;
}

.reset-filter {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  min-height: 40px;
  font-size: 13.5px;
  font-weight: 600;
  color: var(--color-text-secondary);
  cursor: pointer;
}

.user-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  margin: 0 0 var(--space-3);
}

.user-count {
  margin: 0;
  font-weight: 600;
  color: var(--color-text-secondary);
}

.user-page-size {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  font-size: 13.5px;
  color: var(--color-text-secondary);
}

.user-page-size select {
  width: auto;
  height: 36px;
}

.user-table-wrap {
  overflow-x: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}

.user-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
}

.user-table th,
.user-table td {
  padding: 12px 14px;
  text-align: left;
  vertical-align: middle;
}

.user-table th {
  background-color: var(--color-surface-muted);
  color: var(--color-text-secondary);
  font-size: 13px;
  font-weight: 700;
  white-space: nowrap;
}

.user-table td {
  border-top: 1px solid var(--color-border);
}

.user-table tbody tr:hover {
  background-color: var(--color-primary-soft);
}

.user-avatar {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  object-fit: cover;
  display: block;
  border: 1px solid var(--color-border);
}

.status-badge {
  display: inline-block;
  padding: 3px 9px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.status-0 {
  background-color: #fef3c7;
  color: #92400e;
}

.status-1 {
  background-color: #dcfce7;
  color: #15803d;
}

.status-2 {
  background-color: var(--color-danger-bg);
  color: var(--color-danger);
}

.user-date {
  white-space: nowrap;
  color: var(--color-text-secondary);
}

.user-actions,
.user-pagination {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
}

.user-actions .btn {
  height: 34px;
  padding: 0 var(--space-3);
  font-size: 13px;
}

.btn-delete:hover:not(:disabled) {
  color: var(--color-danger);
  background-color: var(--color-danger-bg);
  border-color: var(--color-danger-border);
}

.user-pagination {
  margin-top: var(--space-4);
  justify-content: flex-end;
}

@media (max-width: 640px) {
  .back-home-btn {
    width: 100%;
  }
}

.confirm-backdrop {
  position: fixed;
  inset: 0;
  z-index: 50;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--space-4);
  background: rgba(15, 23, 42, 0.45);
}

.confirm-dialog {
  width: 100%;
  max-width: 440px;
  padding: var(--space-5);
  box-shadow: var(--shadow-lg);
}

.confirm-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  margin-bottom: var(--space-3);
}

.confirm-title {
  margin: 0;
  font-size: 16px;
  font-weight: 700;
  color: var(--color-text);
}

.confirm-close {
  width: 32px;
  height: 32px;
  border: 0;
  border-radius: var(--radius-sm);
  background: transparent;
  color: var(--color-text-muted);
  font-size: 20px;
  line-height: 1;
  cursor: pointer;
}

.confirm-close:hover:not(:disabled) {
  background: var(--color-surface-muted);
  color: var(--color-text);
}

.confirm-desc {
  margin: 0 0 var(--space-5);
  color: var(--color-text-secondary);
  overflow-wrap: anywhere;
}

.confirm-actions {
  display: flex;
  justify-content: flex-end;
  gap: var(--space-2);
}

.btn-danger {
  background-color: var(--color-danger);
  color: #ffffff;
}

.btn-danger:hover:not(:disabled) {
  background-color: #991b1b;
}
</style>
