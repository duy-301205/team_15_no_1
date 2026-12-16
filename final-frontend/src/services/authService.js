import api from './api'

const AUTH_ENDPOINT = '/app/controller/auth.php'

export const authService = {
  /**
   * Đăng nhập chung cho Admin và User.
   * Bỏ qua unauthorizedHandler để phân biệt 401 sai thông tin đăng nhập với 401 hết phiên.
   */
  login(login, password) {
    return api.post(
      `${AUTH_ENDPOINT}?action=login`,
      { login, password },
      { skipUnauthorizedHandler: true },
    )
  },

  /**
   * Lấy thông tin phiên đăng nhập hiện tại từ Backend.
   */
  me() {
    return api.get(`${AUTH_ENDPOINT}?action=me`, { skipUnauthorizedHandler: true })
  },

  /**
   * Đăng xuất và hủy session phía Backend.
   */
  logout() {
    return api.post(`${AUTH_ENDPOINT}?action=logout`, {}, { skipUnauthorizedHandler: true })
  },
}

export default authService
