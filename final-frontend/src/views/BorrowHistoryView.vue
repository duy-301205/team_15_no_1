<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppHeader from '@/components/AppHeader.vue'
import api, { API_BASE_URL } from '@/services/api'

const router = useRouter()
const form = reactive({ device: '', borrower: '' })
let filters = { ...form }
const size = ref(10)
const result = ref({ items: [], total: 0, page: 1 })
const pages = computed(() => Math.max(1, Math.ceil(result.value.total / size.value)))
const loading = ref(true)
const error = ref('')
const failedImages = ref(new Set())
const dialog = ref(null)
const selected = ref(null)
const phases = [
  { field: 'borrow_images', label: 'Ảnh lúc mượn' },
  { field: 'return_images', label: 'Ảnh lúc trả' },
]
let request
let requestedPage = 1

async function load(page = 1) {
  request?.abort()
  request = new AbortController()
  const { signal } = request
  requestedPage = page
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.get('/app/controller/borrow_history.php', {
      params: { ...filters, page, per_page: size.value }, signal,
    })
    if (signal.aborted) return
    result.value = data
    if (page > pages.value) return await load(pages.value)
    failedImages.value.clear()
  } catch (e) {
    if (signal.aborted) return
    if (e.status === 403) router.replace({ path: '/login', query: { reason: 'forbidden' } })
    else error.value = e.message
  } finally {
    if (!signal.aborted) loading.value = false
  }
}
function search() {
  filters = { ...form }
  load()
}
function imageUrl(image) {
  return API_BASE_URL + '/web/borrow/' + encodeURIComponent(image.file_name)
}
function showImage(image, label) {
  selected.value = { url: imageUrl(image), label }
  dialog.value.showModal()
}
onMounted(() => load())
onBeforeUnmount(() => request?.abort())
</script>

<template>
  <div class="page-shell">
    <AppHeader />
    <main class="page-main"><section class="card" aria-labelledby="title">
      <div class="card-header">
        <h1 id="title" class="card-title">Lịch sử mượn trả thiết bị</h1>
        <RouterLink :to="{ name: 'admin-home' }">Trở về trang chủ</RouterLink>
      </div>
      <form @submit.prevent="search">
        <label>Thiết bị<input v-model.trim="form.device" class="form-control" maxlength="255" placeholder="Mã hoặc tên thiết bị"></label>
        <label>Người mượn<input v-model.trim="form.borrower" class="form-control" maxlength="255" placeholder="Tên hoặc email"></label>
        <button class="btn btn-primary">Tìm kiếm</button>
      </form>
      <p v-if="loading" role="status">Đang tải lịch sử…</p>
      <div v-else-if="error" class="alert alert-error" role="alert">
        {{ error }} <button class="btn btn-secondary" @click="load(requestedPage)">Thử lại</button>
      </div>
      <template v-else>
        <p>Tổng số lượt mượn: <strong>{{ result.total }}</strong></p>
        <p v-if="!result.total">Không tìm thấy lượt mượn.</p>
        <table v-else aria-label="Lịch sử mượn trả"><thead><tr>
          <th>STT</th><th>Thiết bị</th><th>Người mượn / Phòng</th><th>Thời gian</th><th>Ghi chú</th><th>Ảnh</th>
        </tr></thead><tbody>
          <tr v-for="(loan, index) in result.items" :key="loan.id">
            <td data-label="STT">{{ (result.page - 1) * size + index + 1 }}</td>
            <td data-label="Thiết bị"><strong>{{ loan.device_code }}</strong><div>{{ loan.device_name }}</div></td>
            <td data-label="Người mượn / Phòng">{{ loan.borrower_name }}<div>{{ loan.borrower_email }}</div><div>{{ loan.classroom_name }} · {{ loan.building }}</div></td>
            <td data-label="Thời gian">
              <strong>{{ loan.returned_date ? 'Đã trả' : 'Đang mượn' }}</strong>
              <div>Lập lượt: {{ loan.created }}</div>
              <div>Mượn dự kiến: {{ loan.start_transaction_plan }}</div><div>Trả dự kiến: {{ loan.end_transaction_plan }}</div>
              <div v-if="loan.returned_date">Đã trả lúc: {{ loan.returned_date }}</div>
            </td>
            <td data-label="Ghi chú"><div>Mượn: {{ loan.borrow_note || '—' }}</div><div>Trả: {{ loan.return_note || '—' }}</div></td>
            <td data-label="Ảnh"><div v-for="phase in phases" :key="phase.field">
              <strong>{{ phase.label }}</strong>
              <div v-if="loan[phase.field].length" class="photos">
                <template v-for="(image, i) in loan[phase.field]" :key="image.id">
                  <small v-if="failedImages.has(image.id)">Ảnh {{ i + 1 }} không tải được</small>
                  <button v-else type="button" @click="showImage(image, phase.label + ' · ' + loan.device_code)">
                    <img :src="imageUrl(image)" :alt="phase.label + ' ' + (i + 1) + ' · ' + loan.device_code" @error="failedImages.add(image.id)">
                  </button>
                </template>
              </div><span v-else> —</span>
            </div></td>
          </tr>
        </tbody></table>
        <nav aria-label="Phân trang">
          <label>Số dòng <select v-model.number="size" @change="load()"><option>10</option><option>20</option></select></label>
          <button class="btn btn-secondary" :disabled="result.page <= 1" @click="load(result.page - 1)">Trước</button>
          <span>Trang {{ result.page }}/{{ pages }}</span>
          <button class="btn btn-secondary" :disabled="result.page >= pages" @click="load(result.page + 1)">Sau</button>
        </nav>
      </template>
      <dialog ref="dialog" aria-labelledby="photo-title" @close="selected = null" @click.self="dialog.close()">
        <section v-if="selected"><header><h2 id="photo-title">{{ selected.label }}</h2>
          <button aria-label="Đóng ảnh" @click="dialog.close()">×</button></header>
          <img :src="selected.url" :alt="selected.label">
          <button class="btn btn-secondary" @click="dialog.close()">Đóng</button>
        </section>
      </dialog>
    </section></main>
  </div>
</template>

<style scoped>
form, nav, dialog header, .photos { display:flex; flex-wrap:wrap; align-items:center; gap:var(--space-2); }
form { align-items:end; margin:var(--space-4) 0; }
form label { display:grid; flex:1 1 180px; gap:4px; }
nav { margin-top:var(--space-4); }
table { width:100%; border-collapse:collapse; font-size:14px; }
td, th { text-align:left; vertical-align:top; padding:8px; border-bottom:1px solid var(--color-border); overflow-wrap:anywhere; }
td[data-label="Ghi chú"] { white-space:pre-wrap; }
.photos button { padding:0; border:0; cursor:zoom-in; }
.photos img { display:block; width:48px; height:48px; object-fit:cover; }
dialog { padding:0; max-width:94vw; border:0; border-radius:8px; }
dialog::backdrop { background:#0009; }
dialog section { padding:16px; }
dialog header { justify-content:space-between; }
dialog img { display:block; max-width:100%; max-height:70vh; object-fit:contain; margin:8px auto; }
@media(max-width:760px) {
  table, tbody, tr, td { display:block; }
  thead { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); }
  tr { margin-bottom:12px; padding:8px; border:1px solid var(--color-border); border-radius:8px; }
  td { border:0; }
  td::before { content:attr(data-label); display:block; color:var(--color-text-secondary); font-size:12px; }
}
</style>
