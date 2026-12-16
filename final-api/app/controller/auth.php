<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/auth.php';

final class AuthController
{
    public function __construct(private UserModel $users, private AdminModel $admins) {}

    public function login(array $input): void
    {
        $login = is_string($input['login'] ?? null) ? trim($input['login']) : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $errors = [];
        if (mb_strlen($login, 'UTF-8') < 4) {
            $errors['login'] = $login === '' ? 'Hãy nhập tên đăng nhập' : 'Hãy nhập tên đăng nhập tối thiểu 4 ký tự';
        }
        if (mb_strlen($password, 'UTF-8') < 6) {
            $errors['password'] = $password === '' ? 'Hãy nhập mật khẩu' : 'Hãy nhập mật khẩu tối thiểu 6 ký tự';
        }
        if ($errors) {
            throw new ApiException(422, 'Vui lòng kiểm tra thông tin đăng nhập.', $errors);
        }

        // Chỉ tìm admin khi email không tồn tại, kể cả khi user nhập sai mật khẩu.
        $user = $this->users->findByEmail($login);
        $account = $user ?? $this->admins->findActiveByLogin($login);
        if (!$account || !password_verify($password, $account['password'])) {
            throw new ApiException(401, 'Tài khoản hoặc mật khẩu không đúng.');
        }

        if ($user) {
            if ($user['status'] === 0) {
                throw new ApiException(403, 'Tài khoản chưa được kích hoạt. Vui lòng kiểm tra email.');
            }
            if ($user['status'] !== 1) {
                throw new ApiException(403, 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.');
            }
            $this->users->recordLogin($user['id']);
            $profile = [
                'role' => 'user',
                'id' => $user['id'],
                'email' => $user['email'],
                'name' => $user['name'],
                'avatar' => $user['avatar'],
            ];
        } else {
            $profile = [
                'role' => 'admin',
                'id' => $account['id'],
                'login_id' => $account['login_id'],
            ];
        }

        json_response(true, 'Đăng nhập thành công.', auth_login($profile));
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    api_init();
    switch ($_GET['action'] ?? '') {
        case 'login':
            require_method(['POST']);
            $input = read_json_body();
            $controller = new AuthController(new UserModel(db()), new AdminModel(db()));
            $controller->login($input);
            break;
        case 'me':
            require_method(['GET']);
            json_response(true, 'Thông tin phiên đăng nhập.', current_user());
        case 'logout':
            require_method(['POST']);
            auth_logout();
            json_response(true, 'Đăng xuất thành công.');
        default:
            throw new ApiException(404, 'Thao tác không tồn tại.');
    }
}
