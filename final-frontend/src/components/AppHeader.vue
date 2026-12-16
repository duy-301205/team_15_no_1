<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuth } from '@/composables/useAuth'
import { API_BASE_URL } from '@/services/api'

const props = defineProps({
  title: {
    type: String,
    default: 'Hệ thống quản lý mượn và trả thiết bị',
  },
  profileRoute: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['profile-click'])

const router = useRouter()
const { user, isAdmin, isUser, logout } = useAuth()

const isDropdownOpen = ref(false)
const isLoggingOut = ref(false)
const logoutError = ref('')
const avatarLoadFailed = ref(false)
const accountMenuRef = ref(null)

const homeRoute = computed(() => (isAdmin.value ? '/admin' : '/user'))

const displayName = computed(() => {
  if (!user.value) {
    return ''
  }
  return isAdmin.value ? user.value.login_id : user.value.name
})

const avatarUrl = computed(() => {
  if (!isUser.value || !user.value?.avatar || avatarLoadFailed.value) {
    return ''
  }
  const avatar = String(user.value.avatar).trim()
  if (!avatar) {
    return ''
  }
  if (avatar.startsWith('http://') || avatar.startsWith('https://') || avatar.startsWith('/')) {
    return avatar
  }
  return `${API_BASE_URL}/web/avatar/${encodeURIComponent(avatar)}`
})

function toggleDropdown() {
  isDropdownOpen.value = !isDropdownOpen.value
}

function closeDropdown() {
  isDropdownOpen.value = false
}

function handleDocumentClick(event) {
  if (!isDropdownOpen.value || !accountMenuRef.value) {
    return
  }
  if (!accountMenuRef.value.contains(event.target)) {
    closeDropdown()
  }
}

function handleKeydown(event) {
  if (event.key === 'Escape' && isDropdownOpen.value) {
    closeDropdown()
  }
}

function handleProfileClick() {
  closeDropdown()
  if (props.profileRoute) {
    router.push(props.profileRoute)
    return
  }
  emit('profile-click')
}

async function handleLogout() {
  if (isLoggingOut.value) {
    return
  }
  logoutError.value = ''
  isLoggingOut.value = true
  try {
    await logout()
    closeDropdown()
    await router.replace('/login')
  } catch (error) {
    closeDropdown()
    logoutError.value = error?.message || 'Đăng xuất thất bại. Vui lòng kiểm tra kết nối và thử lại.'
  } finally {
    isLoggingOut.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick)
  document.addEventListener('keydown', handleKeydown)
})

onUnmounted(() => {
  document.removeEventListener('click', handleDocumentClick)
  document.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <header class="app-header">
    <div class="app-header-inner">
      <RouterLink :to="homeRoute" class="brand">
        <span class="brand-icon" aria-hidden="true">
          <svg
            viewBox="0 0 24 24"
            width="18"
            height="18"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <rect x="2" y="3" width="20" height="14" rx="2" />
            <line x1="8" y1="21" x2="16" y2="21" />
            <line x1="12" y1="17" x2="12" y2="21" />
          </svg>
        </span>
        <span class="brand-title">{{ title }}</span>
      </RouterLink>

      <div v-if="user" ref="accountMenuRef" class="account-menu">
        <span class="avatar-circle">
          <img
            v-if="avatarUrl"
            :src="avatarUrl"
            :alt="displayName"
            class="avatar-img"
            @error="avatarLoadFailed = true"
          />
          <svg
            v-else
            viewBox="0 0 40 40"
            class="avatar-svg"
            aria-hidden="true"
          >
            <rect width="40" height="40" fill="#cbd5e1" />
            <circle cx="20" cy="15.5" r="7.5" fill="#ffffff" fill-opacity="0.9" />
            <path
              d="M5 40c1.2-9 7.6-13.5 15-13.5S33.8 31 35 40z"
              fill="#ffffff"
              fill-opacity="0.9"
            />
          </svg>
        </span>

        <button
          type="button"
          class="account-trigger"
          :aria-expanded="isDropdownOpen"
          aria-haspopup="menu"
          @click="toggleDropdown"
        >
          <span class="account-name">{{ displayName }}</span>
          <span class="account-caret" aria-hidden="true"></span>
        </button>

        <div v-if="isDropdownOpen" class="account-dropdown" role="menu">
          <div class="dropdown-meta">
            Đăng nhập lúc: {{ user.logged_in_at }}
          </div>
          <button
            v-if="isUser"
            type="button"
            class="dropdown-item"
            role="menuitem"
            @click="handleProfileClick"
          >
            Hồ sơ
          </button>
          <button
            type="button"
            class="dropdown-item dropdown-item-danger"
            role="menuitem"
            :disabled="isLoggingOut"
            @click="handleLogout"
          >
            {{ isLoggingOut ? 'Đang đăng xuất...' : 'Đăng xuất' }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="logoutError" class="header-error-bar" role="alert">
      <span>{{ logoutError }}</span>
      <button type="button" class="header-error-close" aria-label="Đóng thông báo" @click="logoutError = ''">
        ×
      </button>
    </div>
  </header>
</template>

<style scoped>
.app-header {
  position: sticky;
  top: 0;
  z-index: 30;
  background-color: var(--color-surface);
  border-bottom: 1px solid var(--color-border);
  box-shadow: var(--shadow-sm);
}

.app-header-inner {
  max-width: 1120px;
  margin: 0 auto;
  padding: var(--space-3) var(--space-4);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-4);
}

.brand {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  color: var(--color-text);
  font-weight: 700;
  text-decoration: none;
  min-width: 0;
}

.brand:hover {
  text-decoration: none;
  color: var(--color-primary);
}

.brand-icon {
  flex: none;
  width: 32px;
  height: 32px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: var(--radius-sm);
  background-color: var(--color-primary-soft);
  border: 1px solid var(--color-primary-border);
  color: var(--color-primary);
}

.brand-title {
  font-size: 15px;
  font-weight: 700;
  letter-spacing: -0.01em;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.account-menu {
  position: relative;
  display: flex;
  align-items: center;
  gap: var(--space-2);
  flex: none;
}

.avatar-circle {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  overflow: hidden;
  flex: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background-color: #cbd5e1;
  border: 1px solid var(--color-border);
}

.avatar-img,
.avatar-svg {
  width: 100%;
  height: 100%;
  display: block;
  object-fit: cover;
}

.account-trigger {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 10px;
  border: 1px solid transparent;
  border-radius: var(--radius-sm);
  background: transparent;
  font-family: inherit;
  font-size: 13.5px;
  font-weight: 600;
  color: var(--color-text);
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease;
}

.account-trigger:hover,
.account-trigger[aria-expanded='true'] {
  background-color: var(--color-primary-soft);
  border-color: var(--color-primary-border);
}

.account-trigger:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
}

.account-name {
  max-width: 180px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.account-caret {
  width: 0;
  height: 0;
  border-left: 4px solid transparent;
  border-right: 4px solid transparent;
  border-top: 5px solid currentColor;
}

.account-dropdown {
  position: absolute;
  right: 0;
  top: calc(100% + 6px);
  min-width: 220px;
  background-color: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  box-shadow: var(--shadow-lg);
  padding: var(--space-1) 0;
  z-index: 40;
}

.dropdown-meta {
  padding: var(--space-2) var(--space-4);
  font-size: 12px;
  color: var(--color-text-muted);
  border-bottom: 1px solid var(--color-border);
  margin-bottom: var(--space-1);
  white-space: nowrap;
}

.dropdown-item {
  width: 100%;
  display: block;
  padding: var(--space-2) var(--space-4);
  border: 0;
  background: transparent;
  font-family: inherit;
  font-size: 13.5px;
  font-weight: 500;
  color: var(--color-text);
  text-align: left;
  cursor: pointer;
}

.dropdown-item:hover:not(:disabled) {
  background-color: var(--color-primary-soft);
  color: var(--color-primary);
}

.dropdown-item-danger:hover:not(:disabled) {
  background-color: var(--color-danger-bg);
  color: var(--color-danger);
}

.dropdown-item:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.header-error-bar {
  max-width: 1120px;
  margin: 0 auto;
  padding: var(--space-2) var(--space-4);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  background-color: var(--color-danger-bg);
  border-top: 1px solid var(--color-danger-border);
  color: var(--color-danger);
  font-size: 13px;
}

.header-error-close {
  border: 0;
  background: transparent;
  color: inherit;
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
  padding: 0 4px;
}

@media (max-width: 640px) {
  .app-header-inner {
    padding: var(--space-2) var(--space-3);
  }

  .brand-title {
    font-size: 14px;
  }

  .account-name {
    max-width: 110px;
  }
}
</style>
