import api from './api'

const endpoint = '/app/controller/device.php'

export default {
  detail(id, signal) {
    return api.get(endpoint, { params: { id }, signal })
  },
  search(params) {
    return api.get(endpoint, { params })
  },
  remove(id) {
    return api.del(endpoint, undefined, { params: { id } })
  },
  types() {
    return api.get(endpoint, { params: { action: 'types' } })
  },
  suggestCode(deviceTypeId) {
    return api.get(endpoint, { params: { action: 'suggest-code', device_type_id: deviceTypeId } })
  },
  validate(formData) {
    return api.post(endpoint, formData, { params: { action: 'validate' } })
  },
  create(formData) {
    return api.post(endpoint, formData, { params: { action: 'create' } })
  },
}
