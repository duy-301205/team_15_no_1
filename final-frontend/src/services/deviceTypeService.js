
import api from './api'

const endpoint = '/app/controller/device_type.php'

export default {
    // Search and list device types.
    search(params, signal) {
        return api.get(endpoint, { params, signal })
    },

    // Get a device type by ID.
    get(id, signal) {
        return api.get(endpoint, {
            params: { id },
            signal,
        })
    },

    // Create a new device type.
    create(data) {
        return api.post(endpoint, data)
    },

    // Update an existing device type.
    update(id, data) {
        return api.put(endpoint, data, {
            params: { id },
        })
    },

    // Delete a device type.
    remove(id) {
        return api.del(endpoint, undefined, {
            params: { id },
        })
    },
}
