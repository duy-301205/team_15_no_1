<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/config.php';
require_once __DIR__ . '/../app/common/db.php';

api_init();
$method = require_method(['GET', 'POST']);
$token = $_GET['token'] ?? '';
$validToken = is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token);
header('Referrer-Policy: no-referrer');

if ($method === 'GET') {
    $frontend = rtrim(app_config('APP_FRONTEND_BASE_URL', 'http://localhost:5173'), '/');
    $query = $validToken ? '?token=' . rawurlencode($token) : '';
    header('Cache-Control: no-store');
    header('Location: ' . $frontend . '/activate' . $query, true, 303);
    exit;
}

$invalidMessage = 'Liên kết kích hoạt không hợp lệ hoặc đã được sử dụng.';
if (!$validToken) {
    throw new ApiException(404, $invalidMessage);
}

$connection = db();
$find = $connection->prepare(
    'SELECT id, token_expired >= NOW() AS valid_until_now
     FROM users WHERE activation_token = ? AND status = 0'
);
$find->execute([$token]);
$user = $find->fetch();
if (!$user || $user['valid_until_now'] === null) {
    throw new ApiException(404, $invalidMessage);
}

if ($user['valid_until_now']) {
    $activate = $connection->prepare(
        "UPDATE users SET status = 1, activation_token = '', token_expired = NULL
         WHERE id = ? AND activation_token = ? AND status = 0 AND token_expired >= NOW()"
    );
    $activate->execute([$user['id'], $token]);
    if ($activate->rowCount() === 1) {
        json_response(true, 'Kích hoạt tài khoản thành công. Bạn có thể đăng nhập.');
    }

    // Kiểm tra lại nếu token hết hạn hoặc bị yêu cầu khác sử dụng trong lúc cập nhật.
    $find->execute([$token]);
    $user = $find->fetch();
}

if ($user && $user['valid_until_now'] === 0) {
    throw new ApiException(410, 'Liên kết kích hoạt đã hết hạn. Vui lòng đăng ký lại.');
}
throw new ApiException(404, $invalidMessage);
