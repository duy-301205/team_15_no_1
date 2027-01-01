<script setup>
import { ref } from 'vue'
import AppHeader from '@/components/AppHeader.vue'

const props = defineProps({ profilePending: Boolean })
const noticeMessage = ref('')

// Khung menu User tại checkpoint T2; các màn hình nghiệp vụ sẽ được tích hợp ở các giai đoạn tiếp theo.
const menuGroups = [
  {
    key: 'borrow-return',
    title: 'Mượn / trả thiết bị',
    items: [
      { key: 'devices-search', label: 'Tìm kiếm thiết bị' },
    ],
  },
  {
    key: 'account',
    title: 'Tài khoản',
    items: [
      { key: 'user-profile', label: 'Hồ sơ' },
    ],
  },
]

function handlePendingFeature(label) {
  noticeMessage.value = `Chức năng "${label}" chưa được tích hợp trong phạm vi checkpoint T2.`
}
</script>

<template>
  <div class="page-shell">
    <AppHeader @profile-click="handlePendingFeature('Hồ sơ')" />

    <main class="page-main">
      <section v-if="props.profilePending" class="card">
        <h1 class="card-title">Hồ sơ</h1>
        <p>Chức năng Hồ sơ sẽ được tích hợp ở chặng T5.</p>
      </section>
      <section v-else class="card" aria-labelledby="user-home-heading">
        <div class="card-header">
          <div>
            <h1 id="user-home-heading" class="card-title">TRANG CHỦ (USER)</h1>
            <p class="card-subtitle">Khung điều hướng các chức năng dành cho giáo viên.</p>
          </div>
        </div>

        <div v-if="noticeMessage" class="alert alert-info" role="status">
          {{ noticeMessage }}
        </div>

        <div class="menu-grid">
          <div v-for="group in menuGroups" :key="group.key" class="menu-group">
            <h2 class="menu-group-title">{{ group.title }}</h2>
            <ul class="menu-group-list">
              <li v-for="item in group.items" :key="item.key">
                <RouterLink v-if="item.to" :to="item.to" class="menu-item-btn">
                  <span>{{ item.label }}</span>
                </RouterLink>
                <button
                  v-else
                  type="button"
                  class="menu-item-btn"
                  @click="handlePendingFeature(item.label)"
                >
                  <span>{{ item.label }}</span>
                  <span class="menu-item-tag">Chờ tích hợp</span>
                </button>
              </li>
            </ul>
          </div>
        </div>
      </section>
    </main>
  </div>
</template>
