<?php
declare(strict_types=1);

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../model/admin.php';
require_once __DIR__ . '/../model/user.php';

function auth_init(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name('final_course_session');
    if (!session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_httponly' => true,
        'cookie_secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_samesite' => 'Lax',
        'cookie_path' => '/',
    ])) {
        throw new RuntimeException('Không thể khởi tạo phiên đăng nhập.');
    }
}

// Chỉ nhận các trường công khai do controller chọn sau khi xác thực.
function auth_login(array $account): array
{
    auth_init();
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Không thể làm mới phiên đăng nhập.');
    }

    $account['logged_in_at'] = date('Y-m-d H:i');
    $_SESSION = [$account['role'] => $account];
    return $account;
}

function auth_logout(): void
{
    auth_init();
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $cookie['path'], $cookie['domain'],
        $cookie['secure'], $cookie['httponly']);
    session_destroy();
}

function current_user(): array
{
    auth_init();
    $account = $_SESSION['user'] ?? $_SESSION['admin'] ?? null;
    if (!$account) {
        throw new ApiException(401, 'Vui lòng đăng nhập.');
    }

    // Tài khoản có thể bị khóa sau khi đã đăng nhập.
    $model = $account['role'] === 'user' ? new UserModel(db()) : new AdminModel(db());
    if (!$model->isActive($account['id'])) {
        auth_logout();
        throw new ApiException(401, 'Phiên đăng nhập đã hết hiệu lực.');
    }
    return $account;
}

function require_role(string $role): array
{
    $account = current_user();
    if ($account['role'] !== $role) {
        throw new ApiException(403, 'Bạn không có quyền truy cập.');
    }
    return $account;
}

function require_admin(): array
{
    return require_role('admin');
}

function require_user(): array
{
    return require_role('user');
}
