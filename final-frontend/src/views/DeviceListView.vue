<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppHeader from '@/components/AppHeader.vue'
import service from '@/services/deviceService'
import { API_BASE_URL } from '@/services/api'

const router = useRouter()
const form = reactive({ q: '', device_type_id: '', available_flag: [], borrowed: [] })
const filters = ref({})
const types = ref([])
const rows = ref([])
const total = ref(0)
const page = ref(1)
const size = ref(10)
const pages = computed(() => Math.max(1, Math.ceil(total.value / size.value)))
const busy = ref(false)
const pending = ref(null)
const deleting = ref(false)
const error = ref('')
const actionError = ref('')
const typeError = ref('')
const missingImages = ref(new Set())
const notice = ref('')
let request = 0

function report(e, target = error) {
  if (e.status === 403) router.replace({ path: '/login', query: { reason: 'forbidden' } })
  else target.value = e.message
}
async function load(target = 1) {
  const current = ++request
  busy.value = true
  error.value = ''
  try {
    const { data } = await service.search({ ...filters.value, page: target, per_page: size.value })
    if (current !== request) return
    total.value = data.total
    if (target > pages.value) return await load(pages.value)
    rows.value = data.items
    missingImages.value.clear()
    page.value = target
  } catch (e) {
    if (current === request) report(e)
  } finally {
    if (current === request) busy.value = false
  }
}
function search() {
  filters.value = { q: form.q, device_type_id: form.device_type_id }
  for (const field of ['available_flag', 'borrowed']) {
    if (form[field].length === 1) filters.value[field] = form[field][0]
  }
  notice.value = ''
  actionError.value = ''
  load()
}
async function remove() {
  if (deleting.value || !pending.value) return
  deleting.value = true
  actionError.value = ''
  notice.value = ''
  const device = pending.value
  try {
    await service.remove(device.id)
    notice.value = 'Đã xóa thiết bị ' + device.code + '.'
    await load(page.value)
  } catch (e) {
    await load(page.value)
    report(e, actionError)
  } finally {
    pending.value = null
    deleting.value = false
  }
}
async function loadTypes() {
  typeError.value = ''
  try {
    types.value = (await service.types()).data.items
  } catch (e) {
    report(e, typeError)
  }
}
onMounted(() => {
  load()
  loadTypes()
})
</script>

<template>
  <div class="page-shell">
    <AppHeader />
    <main class="page-main"><section class="card">
      <div class="card-header">
        <h1 class="card-title">Tìm kiếm thiết bị</h1>
        <RouterLink :to="{ name: 'devices-create' }">Đăng ký thiết bị</RouterLink>
      </div>
      <form class="filters" @submit.prevent="search">
        <label>Từ khóa<input v-model.trim="form.q" maxlength="100" placeholder="Mã, tên hoặc mô tả"></label>
        <label>Loại thiết bị<select v-model="form.device_type_id"><option value="">Tất cả</option>
          <option v-for="type in types" :key="type.id" :value="type.id">{{ type.name }}</option>
        </select></label>
        <fieldset><legend>Khả dụng</legend>
          <label><input v-model="form.available_flag" type="checkbox" value="1"> Khả dụng</label>
          <label><input v-model="form.available_flag" type="checkbox" value="0"> Đang hỏng</label>
        </fieldset>
        <fieldset><legend>Tình trạng mượn</legend>
          <label><input v-model="form.borrowed" type="checkbox" value="0"> Đang rảnh</label>
          <label><input v-model="form.borrowed" type="checkbox" value="1"> Đang mượn</label>
        </fieldset>
        <button class="btn btn-primary">Tìm kiếm</button>
      </form>
      <p v-if="notice" role="status">{{ notice }}</p>
      <p v-if="typeError" role="alert">{{ typeError }} <button @click="loadTypes">Tải lại loại thiết bị</button></p>
      <p v-if="actionError" role="alert" class="alert alert-error">{{ actionError }}</p>
      <p v-if="error" role="alert" class="alert alert-error">{{ error }}</p>
      <p v-if="busy" role="status">Đang tải thiết bị…</p>
      <template v-else-if="!error">
        <p>Tổng số thiết bị: <strong>{{ total }}</strong></p>
        <p v-if="!rows.length">Không tìm thấy thiết bị.</p>
        <table v-else><thead><tr>
          <th v-for="label in ['STT','Ảnh','Mã','Tên','Loại','Khả dụng','Tình trạng mượn','Thao tác']" :key="label">{{ label }}</th>
        </tr></thead><tbody>
          <tr v-for="(device, index) in rows" :key="device.id">
            <td data-label="STT">{{ (page - 1) * size + index + 1 }}</td>
            <td data-label="Ảnh"><img v-if="device.image && !missingImages.has(device.image)" :src="API_BASE_URL + '/web/device/' + encodeURIComponent(device.image)" :alt="device.name" @error="missingImages.add(device.image)"><span v-else>{{ device.image ? 'Ảnh không tải được' : 'Chưa có ảnh' }}</span></td>
            <td data-label="Mã">{{ device.code }}</td><td data-label="Tên">{{ device.name }}</td>
            <td data-label="Loại">{{ device.type_name }}</td>
            <td data-label="Khả dụng">{{ device.available_flag ? 'Khả dụng' : 'Đang hỏng' }}</td>
            <td data-label="Tình trạng mượn">{{ device.borrowed ? 'Đang mượn' : 'Đang rảnh' }}</td>
            <td data-label="Thao tác"><template v-if="!device.borrowed">
              <RouterLink v-if="router.hasRoute('devices-edit')" :to="{ name: 'devices-edit', params: { id: device.id } }">Sửa</RouterLink>
              <button v-else disabled title="Chờ tích hợp chức năng sửa thiết bị">Sửa</button>
              <small v-if="device.has_history">Thiết bị đã có lịch sử mượn. Hãy bỏ chọn Khả dụng khi sửa để ngừng cho mượn.</small>
              <button :disabled="device.has_history" @click="pending = device">Xóa</button>
            </template></td>
          </tr>
        </tbody></table>
        <nav aria-label="Phân trang thiết bị">
          <label>Số dòng <select v-model.number="size" @change="load()"><option>10</option><option>20</option></select></label>
          <button :disabled="page <= 1" @click="load(page-1)">Trước</button>
          <span>Trang {{ page }}/{{ pages }}</span>
          <button :disabled="page >= pages" @click="load(page+1)">Sau</button>
        </nav>
      </template>
      <RouterLink to="/admin">Trở về trang chủ</RouterLink>
      <div v-if="pending" class="overlay" @keydown.esc="!deleting && (pending = null)">
        <section class="card" role="alertdialog" aria-modal="true" aria-labelledby="confirm">
          <h2 id="confirm">Xóa thiết bị {{ pending.code }}?</h2><p>{{ pending.name }}</p>
          <button autofocus :disabled="deleting" @click="pending=null">Hủy</button>
          <button :disabled="deleting" @click="remove">Xác nhận xóa</button>
        </section>
      </div>
    </section></main>
  </div>
</template>

<style scoped>
.filters, nav {display:flex; flex-wrap:wrap; gap:12px; align-items:end; margin:18px 0}
fieldset {border:0; padding:0; margin:0}
fieldset label {display:block}
.filters > label {display:grid; gap:5px; flex:1 1 155px}
input, select, button {padding:8px; border:1px solid var(--color-border); border-radius:6px}
button {cursor:pointer}
button:disabled {cursor:default; opacity:.6}
table {width:100%; border-collapse:collapse}
td, th {text-align:left; padding:8px; border-bottom:1px solid var(--color-border); overflow-wrap:anywhere}
img {width:52px; height:52px; object-fit:contain}
.overlay {position:fixed; inset:0; background:#0006; display:grid; place-items:center; z-index:10}
@media(max-width:720px){
  table,tbody,tr,td {display:block}
  thead {position:absolute; clip-path:inset(50%); width:1px; height:1px; overflow:hidden}
  tr {margin:12px 0; border:1px solid var(--color-border); border-radius:8px}
  td {display:grid; grid-template-columns:105px 1fr; align-items:center}
  td::before {content:attr(data-label); font-weight:600}
  td button {grid-column:2}
}
</style>
