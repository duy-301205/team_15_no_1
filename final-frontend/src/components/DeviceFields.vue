<script setup>
defineProps({
  form: { type: Object, required: true },
  types: { type: Array, required: true },
  errors: { type: Object, default: () => ({}) },
  suggestion: { type: String, default: '' },
  pendingSuggestion: Boolean,
})
const emit = defineEmits(['change-type', 'edit-code', 'changed'])
</script>

<template>
  <div class="details">
    <label for="device-type">Loại thiết bị</label>
    <select id="device-type" v-model="form.device_type_id" class="form-control" required @change="emit('change-type')">
      <option disabled value="">Chọn loại thiết bị</option>
      <option v-for="type in types" :key="type.id" :value="type.id">{{ type.code }} – {{ type.name }}</option>
    </select>
    <small v-if="errors.device_type_id" class="form-error" role="alert">{{ errors.device_type_id }}</small>
    <label for="device-code">Mã thiết bị</label>
    <input id="device-code" v-model="form.code" class="form-control" required @input="emit('edit-code')" />
    <small v-if="pendingSuggestion || suggestion" role="status">{{ suggestion || 'Đang lấy mã gợi ý…' }}</small>
    <small v-if="errors.code" class="form-error" role="alert">{{ errors.code }}</small>
    <label for="device-name">Tên thiết bị</label>
    <input id="device-name" v-model="form.name" class="form-control" required @input="emit('changed', 'name')" />
    <small v-if="errors.name" class="form-error" role="alert">{{ errors.name }}</small>
    <label for="device-description">Mô tả thêm</label>
    <textarea id="device-description" v-model="form.description" class="form-control" rows="4" required @input="emit('changed', 'description')"></textarea>
    <small v-if="errors.description" class="form-error" role="alert">{{ errors.description }}</small>
    <label><input v-model="form.available" type="checkbox" @change="emit('changed', 'available_flag')" /> Khả dụng</label>
    <small v-if="errors.available_flag" class="form-error" role="alert">{{ errors.available_flag }}</small>
  </div>
</template>

<style scoped>
.details { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
label { font-weight: 600; margin-top: var(--space-2); }
textarea.form-control { height: auto; resize: vertical; }
small { overflow-wrap: anywhere; }
</style>
