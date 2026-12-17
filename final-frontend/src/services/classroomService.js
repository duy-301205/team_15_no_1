import api from './api'

const endpoint = '/app/controller/classroom.php'

export default {
  search(params, signal) {
    return api.get(endpoint, { params, signal })
  },
  remove(id) {
    return api.del(endpoint, undefined, { params: { id } })
  },
}