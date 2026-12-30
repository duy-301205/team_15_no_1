<script setup>
import ClassroomCreateView from './ClassroomCreateView.vue'

defineProps({ id: { type: String, required: true } })
</script>

<template>
  <ClassroomCreateView :key="id" :edit-id="id" />
</template>
