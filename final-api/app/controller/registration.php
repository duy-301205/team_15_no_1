<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/image_upload.php';
require_once __DIR__ . '/../common/mail.php';

const REGISTRATION_AVATAR_DIRECTORY = __DIR__ . '/../../web/avatar';

function validate_registration(array $input, ?array $avatar): array
{
    $values = [];
    foreach (['email', 'password', 'confirmation', 'name', 'introduction'] as $field) {
        $value = is_string($input[$field] ?? null) ? $input[$field] : '';
        $values[$field] = in_array($field, ['password', 'confirmation'], true) ? $value : trim($value);
    }
    ['email' => $email, 'password' => $password, 'confirmation' => $confirmation,
        'name' => $name, 'introduction' => $introduction] = $values;
    $errors = [
        'email' => match (true) {
            $email === '' => 'Hãy nhập email.',
            mb_strlen($email) > 100 => 'Không nhập quá 100 ký tự.',
            !filter_var($email, FILTER_VALIDATE_EMAIL) => 'Email không đúng định dạng.',
            default => null,
        },
        'password' => match (true) {
            $password === '' => 'Hãy nhập mật khẩu.',
            mb_strlen($password) < 8 || mb_strlen($password) > 32 => 'Mật khẩu từ 8 đến 32 ký tự.',
            !preg_match('/\p{L}/u', $password) || !preg_match('/[0-9]/', $password) || str_contains($password, "\0")
                => 'Mật khẩu phải có cả chữ và số.',
            default => null,
        },
        'confirmation' => match (true) {
            $confirmation === '' => 'Hãy nhập lại mật khẩu.',
            $confirmation !== $password => 'Mật khẩu nhập lại không khớp.',
            default => null,
        },
        'name' => match (true) {
            $name === '' => 'Hãy nhập tên hiển thị.',
            mb_strlen($name) > 50 => 'Không nhập quá 50 ký tự.',
            default => null,
        },
        'avatar' => validateImage($avatar, required: false),
        'introduction' => mb_strlen($introduction) > 1000 ? 'Không nhập quá 1000 ký tự.' : null,
    ];
    $errors = array_filter($errors);
    if ($errors) {
        throw new ApiException(422, 'Vui lòng kiểm tra thông tin đăng ký.', $errors);
    }
    return $values;
}

function registration_existing_user(PDO $db, string $email, bool $lock = false): ?array
{
    $query = $db->prepare(
        'SELECT id, password, name, avatar, introduction, activation_token, token_expired,
                created, updated, (status = 0 AND created < NOW() - INTERVAL 1 DAY) AS replaceable
         FROM users WHERE email = ?' . ($lock ? ' FOR UPDATE' : '')
    );
    $query->execute([$email]);
    $user = $query->fetch();
    if ($user && !$user['replaceable']) {
        throw new ApiException(422, 'Vui lòng kiểm tra thông tin đăng ký.', ['email' => 'Email đã được đăng ký.']);
    }
    return $user ?: null;
}

function register_user(PDO $db, array $values, ?array $avatar): void
{
    $avatarName = '';
    $token = bin2hex(random_bytes(32));
    // Email duy nhất do DB kiểm tra; chỉ khóa bản ghi hiện có để xử lý đăng ký lại.
    $db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $db->beginTransaction();
    try {
        $oldUser = registration_existing_user($db, $values['email'], true);
        if (($avatar['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $directory = REGISTRATION_AVATAR_DIRECTORY;
            if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new ApiException(500, 'Không thể tạo thư mục lưu ảnh.');
            }
            $extension = strtolower(pathinfo($avatar['name'], PATHINFO_EXTENSION));
            $name = uniqid() . '.' . $extension;
            if (!move_uploaded_file($avatar['tmp_name'], $directory . '/' . $name)) {
                throw new ApiException(500, 'Không thể lưu ảnh. Vui lòng thử lại.');
            }
            $avatarName = $name;
        }

        $details = [
            password_hash($values['password'], PASSWORD_ARGON2ID),
            $values['name'],
            $avatarName,
            $token,
            $values['introduction'],
        ];
        if ($oldUser) {
            $userId = $oldUser['id'];
            $update = $db->prepare(
                'UPDATE users SET password = ?, name = ?, avatar = ?, activation_token = ?,
                 introduction = ?, token_expired = NOW() + INTERVAL 24 HOUR, created = NOW()
                 WHERE id = ?'
            );
            $update->execute([...$details, $userId]);
        } else {
            $insert = $db->prepare(
                'INSERT INTO users (email, password, name, avatar, status, activation_token, introduction, token_expired)
                 VALUES (?, ?, ?, ?, 0, ?, ?, NOW() + INTERVAL 24 HOUR)'
            );
            $insert->execute([$values['email'], ...$details]);
            $userId = (int) $db->lastInsertId();
        }
        // SMTP chỉ nhận link sau khi token đã được lưu và các kết nối khác có thể đọc.
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($avatarName !== '') {
            deleteImage($avatarName, REGISTRATION_AVATAR_DIRECTORY);
        }
        // Hai yêu cầu cùng đăng ký một email có thể gặp lỗi trùng khóa khi ghi.
        if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) {
            throw new ApiException(422, 'Vui lòng kiểm tra thông tin đăng ký.', ['email' => 'Email đã được đăng ký.']);
        }
        throw $error;
    }

    $baseUrl = rtrim(app_config('APP_API_BASE_URL', 'http://localhost:8000'), '/');
    $link = $baseUrl . '/user/activate.php?token=' . $token;
    $body = "Xin chào {$values['name']},\n"
        . "Bạn vừa đăng ký tài khoản bằng email này. Bấm vào liên kết sau để kích hoạt trong vòng 24 giờ:\n"
        . $link . "\nNếu liên kết đã hết hạn, vui lòng đăng ký lại bằng cùng địa chỉ email.\n"
        . "Nếu bạn không đăng ký, hãy bỏ qua email này.";
    try {
        $sent = send_app_mail($values['email'], '[Quản lý mượn trả thiết bị] Kích hoạt tài khoản', $body);
    } catch (Throwable $error) {
        error_log($error->getMessage());
        $sent = false;
    }
    if (!$sent) {
        // Chỉ hoàn tác phiên đăng ký đang chờ mang đúng token vừa lưu.
        try {
            if (undo_pending_registration($db, $userId, $token, $oldUser) && $avatarName !== '') {
                deleteImage($avatarName, REGISTRATION_AVATAR_DIRECTORY);
            }
        } catch (Throwable $error) {
            error_log('Không thể hoàn tác đăng ký sau lỗi gửi thư: ' . $error->getMessage());
        }
        error_log('Không gửi được email kích hoạt tài khoản.');
        throw new ApiException(500, 'Không gửi được email kích hoạt, vui lòng thử lại sau.');
    }

    if (!empty($oldUser['avatar'])) {
        deleteImage($oldUser['avatar'], REGISTRATION_AVATAR_DIRECTORY);
    }
}

function undo_pending_registration(PDO $db, int $userId, string $token, ?array $oldUser): bool
{
    if ($oldUser === null) {
        $delete = $db->prepare('DELETE FROM users WHERE id = ? AND status = 0 AND activation_token = ?');
        $delete->execute([$userId, $token]);
        return $delete->rowCount() === 1;
    }

    $restore = $db->prepare(
        'UPDATE users SET password = ?, name = ?, avatar = ?, introduction = ?,
         activation_token = ?, token_expired = ?, created = ?, updated = ?
         WHERE id = ? AND status = 0 AND activation_token = ?'
    );
    $restore->execute([
        $oldUser['password'], $oldUser['name'], $oldUser['avatar'], $oldUser['introduction'],
        $oldUser['activation_token'], $oldUser['token_expired'], $oldUser['created'], $oldUser['updated'],
        $userId, $token,
    ]);
    return $restore->rowCount() === 1;
}

api_init();
require_method(['POST']);
$action = $_GET['action'] ?? '';
if (!in_array($action, ['validate', 'register'], true)) {
    throw new ApiException(404, 'Thao tác không tồn tại.');
}

auth_init();
$user = $_SESSION['user'] ?? null;
session_write_close();
if ($user && (new UserModel(db()))->isActive($user['id'])) {
    throw new ApiException(403, 'Bạn đã đăng nhập. Vui lòng đến trang Hồ sơ.');
}

$avatar = $_FILES['avatar'] ?? null;
$values = validate_registration($_POST, $avatar);
if ($action === 'validate') {
    registration_existing_user(db(), $values['email']);
    json_response(true, 'Thông tin đăng ký hợp lệ.');
}
register_user(db(), $values, $avatar);
json_response(true, 'Đăng ký thành công.', ['email' => $values['email']], 201);
