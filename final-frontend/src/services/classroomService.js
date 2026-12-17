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
  remove(id) {
    return api.del(endpoint, undefined, { params: { id } })
  },
}
