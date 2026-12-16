<script setup>
import AppHeader from '@/components/AppHeader.vue'
</script>

<template>
  <div class="page-shell">
    <AppHeader />
    <main class="page-main">
      <section class="card">
        <h1 class="card-title">Đăng ký phòng học</h1>
        <p>Biểu mẫu đăng ký đang được hoàn thiện.</p>
        <RouterLink :to="{ name: 'classrooms-search' }">Trở về danh sách phòng học</RouterLink>
      </section>
    </main>
  </div>
</template>
