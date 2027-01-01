<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/image_upload.php';
require_once __DIR__ . '/../common/mail.php';
require_once __DIR__ . '/common.php';

final class UsersController
{
    public function __construct(private PDO $db, private UserModel $users) {}

    public function index(): never
    {
        $status = $_GET['status'] ?? '';
        if (!in_array($status, ['', '0', '1', '2'], true)) {
            throw new ApiException(422, 'Trạng thái không hợp lệ.');
        }
        $reset = $_GET['reset_requested'] ?? '';
        if (!in_array($reset, ['', '0', '1'], true)) {
            throw new ApiException(422, 'Bộ lọc yêu cầu reset không hợp lệ.');
        }
        $pagination = pagination_params($_GET + ['per_page' => 10]);
        if (!in_array($pagination['per_page'], [10, 20], true)) {
            throw new ApiException(422, 'Chỉ hỗ trợ 10 hoặc 20 dòng mỗi trang.');
        }
        $result = $this->users->search(
            search_keyword($_GET),
            $status === '' ? null : (int) $status,
            $reset === '1',
            $pagination
        );
        json_response(true, 'Lấy danh sách user thành công.', $result);
    }

    public function changeStatus(int $id, bool $lock): never
    {
        if (!$this->users->changeStatus($id, $lock ? 1 : 2, $lock ? 2 : 1)) {
            throw new ApiException(409, 'Không thể cập nhật. Tài khoản không tồn tại hoặc đã đổi trạng thái.');
        }
        json_response(true, $lock ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.');
    }

    public function delete(int $id): never
    {
        $this->db->beginTransaction();
        try {
            $user = $this->users->findForUpdate($id);
            if (!$user) {
                throw new ApiException(404, 'Không tìm thấy tài khoản.');
            }
            $borrowing = $this->users->borrowingState($id);
            if ($borrowing === 'borrowing') {
                throw new ApiException(409, 'User đang mượn thiết bị, không thể xóa.');
            }
            if ($borrowing === 'history') {
                throw new ApiException(409, 'User đã có lịch sử mượn, không thể xóa.');
            }
            $this->users->delete($id);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        if ($user['avatar'] !== '') {
            deleteImage($user['avatar'], __DIR__ . '/../../web/avatar');
        }
        json_response(true, 'Đã xóa tài khoản.');
    }

    public function resetPassword(int $id): never
    {
        $password = $this->generatePassword();
        $hash = password_hash($password, PASSWORD_ARGON2ID);
        $this->db->beginTransaction();
        try {
            if (!$this->users->setRequestedPassword($id, $hash)) {
                throw new ApiException(409, 'Yêu cầu cấp lại mật khẩu đã được xử lý hoặc không tồn tại.');
            }
            $user = $this->users->findForUpdate($id);
            $body = "Xin chào {$user['name']},\n"
                . "Theo yêu cầu của bạn, quản trị viên đã cấp lại mật khẩu.\n"
                . "Mật khẩu mới: {$password}\n"
                . "Hãy đăng nhập và đổi mật khẩu ngay tại màn hình Hồ sơ.\n"
                . 'Nếu bạn không yêu cầu, hãy liên hệ quản trị viên.';
            try {
                $sent = send_app_mail($user['email'], '[Quản lý mượn trả thiết bị] Mật khẩu mới của bạn', $body);
            } catch (Throwable) {
                $sent = false;
            }
            if (!$sent) {
                error_log('Không gửi được email cấp lại mật khẩu.');
                throw new ApiException(500, 'Không gửi được email, vui lòng thử lại.');
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        json_response(true, "Đã gửi mật khẩu mới tới {$user['email']}.");
    }

    private function generatePassword(): string
    {
        $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        do {
            $password = '';
            for ($i = 0; $i < 10; $i++) {
                $password .= $characters[random_int(0, strlen($characters) - 1)];
            }
        } while (!preg_match('/[A-Z]/', $password)
            || !preg_match('/[a-z]/', $password)
            || !preg_match('/[0-9]/', $password));
        return $password;
    }
}

api_init();
$method = require_method(['GET', 'POST', 'DELETE']);
require_admin();
session_write_close();
$db = db();
$controller = new UsersController($db, new UserModel($db));
if ($method === 'GET') {
    $controller->index();
}
$id = positive_integer($_GET['id'] ?? null, 'id');
if ($method === 'DELETE') {
    $controller->delete($id);
}
match ($_GET['action'] ?? '') {
    'lock' => $controller->changeStatus($id, true),
    'unlock' => $controller->changeStatus($id, false),
    'reset-password' => $controller->resetPassword($id),
    default => throw new ApiException(404, 'Thao tác không tồn tại.'),
};
