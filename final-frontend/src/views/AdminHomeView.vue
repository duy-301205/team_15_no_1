
<script setup>
import { ref } from 'vue'
import AppHeader from '@/components/AppHeader.vue'

const noticeMessage = ref('')

// Khung menu Admin theo thứ tự giao diện mẫu.
const menuGroups = [
  {
    key: 'users',
    title: 'Quản lý user',
    items: [
      { key: 'users-search', label: 'Tìm kiếm' },
    ],
  },
  {
    key: 'classrooms',
    title: 'Phòng học',
    items: [
      {
        key: 'classrooms-search',
        to: { name: 'classrooms-search' },
        label: 'Tìm kiếm',
      },
      {
        key: 'classrooms-create',
        to: { name: 'classrooms-create' },
        label: 'Thêm mới',
      },
    ],
  },
  {
    key: 'device-types',
    title: 'Loại thiết bị',
    items: [
      {
        key: 'device-types-search',
        to: '/admin/device-types',
        label: 'Tìm kiếm',
      },
      {
        key: 'device-types-create',
        to: '/admin/device-types',
        label: 'Thêm mới',
      },
    ],
  },
  {
    key: 'devices',
    title: 'Thiết bị',
    items: [
      { key: 'devices-search', label: 'Tìm kiếm', to: { name: 'devices-search' } },
      { key: 'devices-create', label: 'Thêm mới', to: { name: 'devices-create' } },
    ],
  },
  {
    key: 'transactions',
    title: 'Lịch sử mượn',
    items: [
      { key: 'transactions-history', label: 'Xem lịch sử' },
    ],
  },
]

const overviewSlots = [
  { key: 'devices', label: 'Thiết bị' },
  { key: 'borrowing', label: 'Đang được mượn' },
  { key: 'overdue', label: 'Quá hạn trả' },
  { key: 'today', label: 'Lượt mượn hôm nay' },
]

function handlePendingFeature(groupTitle, itemLabel) {
  noticeMessage.value = `Chức năng "${groupTitle} - ${itemLabel}" chưa được tích hợp trong phạm vi checkpoint T2.`
}
</script>

<template>
  <div class="page-shell">
    <AppHeader />

    <main class="page-main">
      <section class="card" aria-labelledby="admin-home-heading">
        <div class="card-header">
          <div>
            <h1 id="admin-home-heading" class="card-title">
              TRANG CHỦ (ADMIN)
            </h1>
            <p class="card-subtitle">
              Khung điều hướng các nhóm chức năng quản trị hệ thống.
            </p>
          </div>
        </div>

        <div v-if="noticeMessage" class="alert alert-info" role="status">
          {{ noticeMessage }}
        </div>

        <div class="menu-grid">
          <div
            v-for="group in menuGroups"
            :key="group.key"
            class="menu-group"
          >
            <h2 class="menu-group-title">{{ group.title }}</h2>

            <ul class="menu-group-list">
              <li v-for="item in group.items" :key="item.key">
                <RouterLink
                  v-if="item.to"
                  :to="item.to"
                  class="menu-item-btn"
                >
                  <span>{{ item.label }}</span>
                </RouterLink>

                <button
                  v-else
                  type="button"
                  class="menu-item-btn"
                  @click="handlePendingFeature(group.title, item.label)"
                >
                  <span>{{ item.label }}</span>
                  <span class="menu-item-tag">Chờ tích hợp</span>
                </button>
              </li>
            </ul>
          </div>
        </div>

        <!-- Vị trí tích hợp phần Tổng quan hôm nay và Đang quá hạn trả (thành viên C - T5) -->
        <div class="integration-section">
          <div class="section-heading-row">
            <h2 class="section-heading">Tổng quan hôm nay</h2>
            <span class="menu-item-tag">Chờ tích hợp (T5)</span>
          </div>

          <div class="overview-slot-grid">
            <div
              v-for="slot in overviewSlots"
              :key="slot.key"
              class="overview-slot-card"
            >
              <span class="overview-slot-label">{{ slot.label }}</span>
              <span class="overview-slot-value">--</span>
            </div>
          </div>
        </div>

        <div class="integration-section">
          <div class="section-heading-row">
            <h2 class="section-heading">Đang quá hạn trả</h2>
            <span class="menu-item-tag">Chờ tích hợp (T5)</span>
          </div>

          <div class="overdue-slot-box">
            Khu vực hiển thị danh sách thiết bị quá hạn trả sẽ được tích hợp ở giai đoạn T5.
          </div>
        </div>
      </section>
    </main>
  </div>
</template>

<style scoped>
.integration-section {
  margin-top: var(--space-6);
  padding-top: var(--space-5);
  border-top: 1px solid var(--color-border);
}

.section-heading-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  margin-bottom: var(--space-3);
}

.section-heading {
  margin: 0;
  padding-left: var(--space-3);
  border-left: 3px solid var(--color-primary);
  font-size: 14.5px;
  font-weight: 700;
  color: var(--color-text);
}

.overview-slot-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: var(--space-3);
}

.overview-slot-card {
  padding: var(--space-4);
  border: 1px dashed var(--color-border-strong);
  border-radius: var(--radius-md);
  background-color: var(--color-surface-muted);
  display: flex;
  flex-direction: column;
  gap: var(--space-1);
}

.overview-slot-label {
  font-size: 12.5px;
  color: var(--color-text-secondary);
}

.overview-slot-value {
  font-size: 20px;
  font-weight: 700;
  color: var(--color-text-muted);
}

.overdue-slot-box {
  padding: var(--space-5);
  border: 1px dashed var(--color-border-strong);
  border-radius: var(--radius-md);
  background-color: var(--color-surface-muted);
  text-align: center;
  font-size: 13px;
  color: var(--color-text-muted);
}
</style>
