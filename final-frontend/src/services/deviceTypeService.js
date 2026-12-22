
import api from './api'

const endpoint = '/app/controller/device_type.php'

export default {
    search(params, signal) {
        return api.get(endpoint, { params, signal })
    },

    create(data) {
        return api.post(endpoint, data)
    },

    remove(id) {
        return api.del(endpoint, undefined, { params: { id } })
    },
}
