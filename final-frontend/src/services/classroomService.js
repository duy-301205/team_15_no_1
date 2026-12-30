import api from './api'

const endpoint = '/app/controller/classroom.php'

export default {
  search(params, signal) {
    return api.get(endpoint, { params, signal })
  },
  validate(formData) {
    return api.post(endpoint, formData, { params: { action: 'validate' } })
  },
  create(formData) {
    return api.post(endpoint, formData, { params: { action: 'create' } })
  },
  detail(id) {
    return api.get(endpoint, { params: { id } })
  },
  validateUpdate(id, formData) {
    return api.post(endpoint, formData, { params: { id, action: 'validate-update' } })
  },
  update(id, formData) {
    return api.post(endpoint, formData, { params: { id, action: 'update' } })
  },
  remove(id) {
    return api.del(endpoint, undefined, { params: { id } })
  },
}
