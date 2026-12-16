/**
 * Lớp gọi API dùng chung cho toàn dự án.
 * Tự động gửi kèm session cookie (credentials: 'include') và chuẩn hóa phản hồi JSON từ Backend PHP.
 */

export const API_BASE_URL = (import.meta.env?.VITE_API_BASE_URL || 'http://127.0.0.1:8000').replace(/\/+$/, '')

export class ApiError extends Error {
  constructor(message, { status = 0, code = 0, errors = {}, data = null, isNetworkError = false } = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
    this.errors = errors && typeof errors === 'object' ? errors : {}
    this.data = data
    this.isNetworkError = isNetworkError
  }
}

let unauthorizedHandler = null

/**
 * Đăng ký callback xử lý khi API được bảo vệ trả về 401 (hết phiên hoặc bị hủy phiên).
 * Không kích hoạt cho các request truyền skipUnauthorizedHandler: true (ví dụ: login, me).
 */
export function setUnauthorizedHandler(handler) {
  unauthorizedHandler = typeof handler === 'function' ? handler : null
}

/**
 * Tạo URL đầy đủ tới Backend từ đường dẫn tương đối và query params.
 */
export function buildApiUrl(path, params = null) {
  const normalizedPath = path.startsWith('/') ? path : `/${path}`
  const url = new URL(`${API_BASE_URL}${normalizedPath}`)

  if (params && typeof params === 'object') {
    Object.entries(params).forEach(([key, value]) => {
      if (value === undefined || value === null || value === '') {
        return
      }
      if (Array.isArray(value)) {
        value.forEach((item) => url.searchParams.append(`${key}[]`, String(item)))
      } else {
        url.searchParams.set(key, String(value))
      }
    })
  }

  return url.toString()
}

/**
 * Gửi HTTP request tới Backend PHP.
 * @param {string} path Đường dẫn API (vd: '/app/controller/auth.php?action=login')
 * @param {object} options Tùy chọn fetch và xử lý lỗi
 */
export async function request(path, options = {}) {
  const {
    method = 'GET',
    params = null,
    body = undefined,
    headers = {},
    skipUnauthorizedHandler = false,
    signal,
  } = options

  const url = buildApiUrl(path, params)
  const requestHeaders = { ...headers }
  let requestBody = body

  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData
  if (body !== undefined && !isFormData && typeof body !== 'string') {
    requestBody = JSON.stringify(body)
    if (!requestHeaders['Content-Type']) {
      requestHeaders['Content-Type'] = 'application/json'
    }
  }

  let response
  try {
    response = await fetch(url, {
      method,
      credentials: 'include',
      headers: requestHeaders,
      body: requestBody,
      signal,
    })
  } catch {
    throw new ApiError('Không thể kết nối tới máy chủ. Vui lòng kiểm tra lại kết nối.', {
      status: 0,
      code: 0,
      isNetworkError: true,
    })
  }

  if (response.status === 204) {
    return {
      success: true,
      code: 204,
      message: '',
      data: null,
      errors: {},
    }
  }

  let payload = null
  let isInvalidJson = false
  const contentType = (response.headers.get('content-type') || '').toLowerCase()
  if (contentType.includes('application/json')) {
    try {
      payload = await response.json()
    } catch {
      isInvalidJson = true
    }
  }

  const hasValidObjectPayload = payload !== null && typeof payload === 'object' && !Array.isArray(payload)

  if (!response.ok || !hasValidObjectPayload || isInvalidJson || payload.success === false) {
    const status = response.status || (hasValidObjectPayload ? payload.code : 0) || 500
    const isFormatError = response.ok && (!contentType.includes('application/json') || isInvalidJson || !hasValidObjectPayload)
    const message = isFormatError
      ? 'Phản hồi từ máy chủ không đúng định dạng JSON.'
      : (hasValidObjectPayload && payload.message) || 'Đã xảy ra lỗi khi xử lý yêu cầu.'
    const errors = hasValidObjectPayload ? (payload.errors || {}) : {}
    const apiError = new ApiError(message, {
      status,
      code: (hasValidObjectPayload && payload.code) ? payload.code : status,
      errors,
      data: hasValidObjectPayload ? (payload.data ?? null) : null,
    })

    // Chỉ xóa phiên khi gặp 401 ở API được bảo vệ; không tự động đăng xuất khi gặp 403.
    if (status === 401 && !skipUnauthorizedHandler && unauthorizedHandler) {
      unauthorizedHandler(apiError)
    }

    throw apiError
  }

  return payload
}

export const api = {
  request,
  get: (path, options = {}) => request(path, { ...options, method: 'GET' }),
  post: (path, body = {}, options = {}) => request(path, { ...options, method: 'POST', body }),
  put: (path, body = {}, options = {}) => request(path, { ...options, method: 'PUT', body }),
  del: (path, body = undefined, options = {}) => request(path, { ...options, method: 'DELETE', body }),
}

export default api
