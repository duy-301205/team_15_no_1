<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import AppHeader from '@/components/AppHeader.vue'
import classrooms from '@/services/classroomService'

const router = useRouter()
const building = ref('')
const keyword = ref('')
const size = ref(10)
const rooms = ref([])
const page = ref({ page: 1, per_page: 10, total: 0, total_pages: 1 })
const busy = ref(false)
const error = ref('')
const notice = ref('')
const deleting = ref(false)
let timer
let activeSearch

const firstRow = computed(() => (page.value.page - 1) * page.value.per_page + 1)
const visiblePages = computed(() => {
  const { page: current, total_pages: total } = page.value
  const count = Math.min(5, total)
  const start = Math.max(1, Math.min(current - 2, total - count + 1))
  return Array.from({ length: count }, (_, i) => start + i)
})

async function refresh(number, signal) {
  const { data } = await classrooms.search({
    building: building.value,
    q: keyword.value.trim(),
    page: number,
    per_page: size.value,
  }, signal)
  if (signal.aborted) return
  if (number > data.pagination.total_pages) {
    return refresh(data.pagination.total_pages, signal)
  }
  rooms.value = data.items
  page.value = data.pagination
}

async function load(number, room = null) {
  if (deleting.value) return
  clearTimeout(timer)
  activeSearch?.abort()
  activeSearch = new AbortController()
  const { signal } = activeSearch
  deleting.value = Boolean(room)
  busy.value = true
  error.value = ''
  notice.value = ''
  let deleted = false
  try {
    if (room) {
      const result = await classrooms.remove(room.id)
      if (result.success !== true) throw new Error('Không xác nhận được kết quả xóa.')
      deleted = true
      notice.value = result.message
    }
    await refresh(number, signal)
  } catch (e) {
    if (signal.aborted) return
    if (e.status === 403) {
      await router.replace({ path: '/login', query: { reason: 'forbidden' } })
    } else {
      error.value = e.message || 'Không thể tải danh sách phòng học.'
      if (!room || deleted) rooms.value = []
    }
  } finally {
    if (!signal.aborted) {
      busy.value = false
      deleting.value = false
    }
  }
}

function search() {
  load(1)
}

function reset() {
  building.value = ''
  keyword.value = ''
  search()
}

function remove(room) {
  const message = [
    'Bạn có chắc chắn muốn xóa phòng học này?',
    '',
    `Tên phòng: ${room.name}`,
    `Tòa nhà: ${room.building}`,
    `ID: ${room.id}`,
  ].join('\n')

  if (window.confirm(message)) {
    load(page.value.page, room)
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
      <nav class="breadcrumb" aria-label="Đường dẫn">
        <RouterLink to="/admin">Trang chủ</RouterLink>
        <span aria-hidden="true">/</span>
        <span>Phòng học</span>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Tìm kiếm</span>
      </nav>
      <section class="card" :aria-busy="busy">
        <div class="room-heading">
          <h1>Quản lý phòng học</h1>
          <RouterLink v-if="router.hasRoute('classrooms-create')" class="btn btn-primary"
            :to="{ name: 'classrooms-create' }">
            + Thêm phòng học
          </RouterLink>
          <button v-else type="button" class="btn btn-primary" disabled
            title="Chờ tích hợp màn hình đăng ký phòng học (No3)">
            + Thêm phòng học
          </button>
        </div>
        <form @submit.prevent="search">
          <label>Tòa nhà
            <select v-model="building" class="form-control" :disabled="deleting" @change="search">
              <option value="">Tất cả</option>
              <option v-for="b in ['A5', 'T3', 'T4', 'T5']" :key="b">{{ b }}</option>
            </select>
          </label>
          <label class="keyword">Từ khóa
            <input v-model="keyword" class="form-control" type="search" maxlength="100"
              placeholder="Tên phòng hoặc mô tả" :disabled="deleting" />
          </label>
          <button class="btn btn-primary" :disabled="deleting">Tìm kiếm</button>
          <button type="button" class="btn btn-secondary" :disabled="deleting" @click="reset">Đặt lại</button>
        </form>
        <p v-if="notice" role="status" class="alert alert-info">{{ notice }}</p>
        <p v-if="error" role="alert" class="alert alert-error">{{ error }}</p>
        <div class="toolbar">
          <strong aria-live="polite" v-if="busy">Đang xử lý…</strong>
          <strong v-else-if="!error || rooms.length">Số phòng học tìm thấy: {{ page.total }}</strong>
          <button v-else class="btn btn-secondary" @click="load(1)">Thử lại</button>
          <label>Dòng / trang
            <select v-model.number="size" :disabled="busy" @change="load(1)">
              <option>10</option><option>20</option>
            </select>
          </label>
        </div>
        <div class="scroll">
          <table aria-label="Danh sách phòng học">
            <thead><tr>
              <th>STT</th><th>Tên phòng học</th><th>Tòa nhà</th><th>Mô tả chi tiết</th><th>Thao tác</th>
            </tr></thead>
            <tbody>
              <tr v-for="(room, i) in rooms" :key="room.id" class="room-card">
                <td>{{ firstRow + i }}</td>
                <td><strong>{{ room.name }}</strong></td>
                <td><span class="building">{{ room.building }}</span></td>
                <td>{{ room.description }}</td>
                <td>
                  <div class="actions">
                    <button type="button" class="action edit"
                      :disabled="busy || !router.hasRoute('classrooms-edit')"
                      :title="router.hasRoute('classrooms-edit') ? undefined : 'Chờ tích hợp màn hình sửa No4'"
                      :aria-label="'Sửa ' + room.name"
                      @click="router.push({ name: 'classrooms-edit', params: { id: room.id } })">
                      <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M15 5l4 4M4 16L17 3a2.83 2.83 0 0 1 4 4L8 20l-5 1z" />
                      </svg>
                      Sửa
                    </button>
                    <button type="button" class="action delete" :disabled="busy"
                      :aria-label="'Xóa ' + room.name" @click="remove(room)">
                      <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7" />
                      </svg>
                      Xóa
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!rooms.length && !busy && !error">
                <td colspan="5" class="empty">
                  <div class="empty-content">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <circle cx="10" cy="10" r="6.5" />
                      <path d="M15 15l6 6" />
                    </svg>
                    <div role="status">
                      <strong>Không tìm thấy phòng học</strong>
                      <p>Thử thay đổi từ khóa hoặc chọn tòa nhà khác.</p>
                    </div>
                    <button type="button" class="btn btn-secondary" @click="reset">Xóa bộ lọc</button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <nav v-if="rooms.length" class="pagination" aria-label="Phân trang">
          <span aria-live="polite">
            Hiển thị {{ firstRow }}–{{ firstRow + rooms.length - 1 }} trong {{ page.total }} phòng học
          </span>
          <div class="pages">
            <button aria-label="Trang trước" :disabled="busy || page.page <= 1"
              @click="load(page.page - 1)">‹</button>
            <button v-for="n in visiblePages" :key="n" :aria-label="'Trang ' + n"
              :aria-current="n === page.page ? 'page' : undefined"
              :disabled="busy || n === page.page" @click="load(n)">{{ n }}</button>
            <button aria-label="Trang sau" :disabled="busy || page.page >= page.total_pages"
              @click="load(page.page + 1)">›</button>
          </div>
        </nav>
      </section>
    </main>
  </div>
</template>

<style scoped>
.card { margin-top: 16px; }
.room-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  margin-bottom: 20px;
}
.room-heading .btn { margin-left: auto; text-decoration: none; }
h1 { font-size: 24px; margin: 0; }
@media (max-width: 480px) {
  .room-heading .btn { width: 100%; }
}
form, .toolbar, .pagination, .breadcrumb { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
form { align-items: end; padding-bottom: 20px; border-bottom: 1px solid var(--color-border); }
label { font-size: 14px; font-weight: 600; }
.form-control { margin-top: 6px; min-width: 140px; }
.keyword { flex: 1 1 240px; }
.toolbar { justify-content: space-between; margin: 20px 0 12px; }
.toolbar select { margin-left: 6px; padding: 6px; border: 1px solid var(--color-border-strong); border-radius: 6px; }
.scroll { overflow-x: auto; border: 1px solid var(--color-border); border-radius: 10px; }
table { width: 100%; border-collapse: collapse; text-align: left; font-size: 14px; }
th, td { padding: 14px; white-space: nowrap; }
@media (min-width: 761px) {
  .room-card td { padding-block: 3px; }
  .room-card { transition: background-color .15s ease; }
  .room-card:hover, .room-card:focus-within { background-color: var(--color-primary-soft); }
}
th { background: var(--color-surface-muted); color: var(--color-text-secondary); }
td { border-top: 1px solid var(--color-border); }
td:nth-child(2), td:nth-child(4) { white-space: normal; overflow-wrap: anywhere; min-width: 150px; }
td:nth-child(4) { width: 42%; }
.building { color: var(--color-primary-hover); background: var(--color-primary-soft); padding: 4px 9px; border-radius: 6px; }
.actions, .pages { display: flex; align-items: center; gap: 8px; }
.action, .pages button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 44px;
  padding: 0 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-sm);
  background: white;
  color: var(--color-text-secondary);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
  transition: background-color .15s, border-color .15s, color .15s;
}
.action svg {
  width: 17px;
  height: 17px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.edit, .pages button:enabled:hover {
  color: var(--color-primary-hover);
  background: var(--color-primary-soft);
  border-color: var(--color-primary-border);
}
.delete {
  color: var(--color-danger);
  background: var(--color-danger-bg);
  border-color: var(--color-danger-border);
}
.action:disabled, .pages button:disabled { cursor: not-allowed; opacity: .55; }
.edit:enabled:hover, .pages button[aria-current] {
  background: var(--color-primary);
  border-color: var(--color-primary);
  color: white;
  opacity: 1;
  cursor: default;
}
.edit:enabled:hover { cursor: pointer; }
.delete:enabled:hover { background: var(--color-danger); border-color: var(--color-danger); color: white; }
.action:focus-visible, .pages button:focus-visible { outline: 2px solid var(--color-primary); outline-offset: 2px; }
.breadcrumb { gap: 8px; font-size: 14px; color: var(--color-text-secondary); }
.breadcrumb [aria-hidden] { color: var(--color-text-muted); }
.breadcrumb [aria-current] { font-weight: 600; color: var(--color-text); }
.pagination { justify-content: space-between; margin-top: 16px; font-size: 14px; }
.pages { flex-wrap: wrap; justify-content: center; gap: 4px; }
.pages button { min-width: 40px; padding: 0 6px; }
.pages button:first-child, .pages button:last-child { font-size: 22px; }
@media (max-width: 520px) {
  .pagination { justify-content: center; }
  .pages button { min-width: 32px; padding: 0 4px; }
}
.empty { padding: 36px 16px; text-align: center; white-space: normal; }
.empty-content { display: grid; justify-items: center; gap: 16px; }
.empty-content svg {
  width: 52px;
  height: 52px;
  padding: 12px;
  border-radius: 50%;
  background: var(--color-primary-soft);
  stroke: var(--color-primary);
  stroke-width: 1.8;
  stroke-linecap: round;
  fill: none;
}
.empty-content strong { font-size: 17px; }
.empty-content p { margin: 6px 0 0; color: var(--color-text-secondary); }
@media (max-width: 600px) {
  .card { padding: 14px; }
  form label { width: 100%; }
}
@media (max-width: 760px) {
  .scroll { overflow: visible; border: 0; }
  table { display: block; }
  thead {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
  }
  tbody { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
  .room-card {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: baseline;
    gap: 8px;
    padding: 14px;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
  }
  .room-card td { padding: 0; border: 0; min-width: 0; }
  .room-card td:first-child { color: var(--color-text-muted); font-size: 13px; }
  .room-card td:first-child::after { content: '.'; }
  .room-card td:nth-child(2) { font-size: 16px; }
  .building { display: inline-block; font-weight: 600; }
  .room-card td:nth-child(4) {
    grid-column: 1 / -1;
    width: auto;
    color: var(--color-text-secondary);
    line-height: 1.5;
  }
  .room-card td:last-child {
    grid-column: 1 / -1;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 4px;
  }
  .actions { justify-content: flex-end; }
  .empty { display: block; padding: 24px 8px; white-space: normal; }
}
</style>