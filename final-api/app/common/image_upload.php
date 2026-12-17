<?php
declare(strict_types=1);

require_once __DIR__ . '/api.php';

const IMAGE_MAX_BYTES = 2 * 1024 * 1024;
const IMAGE_MIME_TYPES = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
];

// Kiểm tra từng tệp trong $_FILES. Trả về null nếu hợp lệ.
function validateImage(
    ?array $file,
    int $maxSize = IMAGE_MAX_BYTES,
    bool $required = true,
    string $label = 'Avatar'
): ?string {
    $status = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($status === UPLOAD_ERR_NO_FILE) {
        return $required ? 'Hãy chọn ' . mb_strtolower($label, 'UTF-8') . '.' : null;
    }

    $limit = $maxSize / (1024 * 1024);
    $tooLarge = "{$label} không vượt quá {$limit}MB.";
    if (in_array($status, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        return $tooLarge;
    }
    $tmp = $file['tmp_name'] ?? null;
    if ($status !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
        return 'Không thể tải ảnh lên. Vui lòng chọn lại ảnh.';
    }
    if (filesize($tmp) > $maxSize) {
        return $tooLarge;
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $expected = IMAGE_MIME_TYPES[$extension] ?? null;
    $invalid = "{$label} phải là ảnh jpg, jpeg, png hoặc gif.";
    if ($expected === null || (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== $expected) {
        return $invalid;
    }
    $info = @getimagesize($tmp);
    return ($info['mime'] ?? null) === $expected ? null : $invalid;
}

// Thư mục đích do controller chỉ định. DB chỉ lưu tên tệp trả về.
function saveImage(array $file, string $directory, int $maxSize = IMAGE_MAX_BYTES): string
{
    $error = validateImage($file, $maxSize);
    if ($error !== null) {
        throw new ApiException(422, $error);
    }
    return saveValidatedImage($file, $directory);
}

// Chỉ dùng với đúng tệp đã qua validateImage() trong cùng request.
function saveValidatedImage(array $file, string $directory): string
{
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new ApiException(500, 'Không thể tạo thư mục lưu ảnh.');
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $name = bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $name)) {
        throw new ApiException(500, 'Không thể lưu ảnh. Vui lòng thử lại.');
    }
    return $name;
}

// Cho phép gọi lại khi tệp đã được dọn. Không che lỗi gốc khi rollback.
function deleteImage(string $name, string $directory): bool
{
    if (!preg_match('/\A[a-zA-Z0-9_-]+\.(?:jpe?g|png|gif)\z/i', $name)) {
        return false;
    }
    $path = $directory . '/' . $name;
    if (!file_exists($path)) {
        // Sau khi thư mục được tạo lại, PHP có thể vẫn giữ đường dẫn cũ của thư mục cha.
        clearstatcache(true);
        if (!file_exists($path)) {
            return true;
        }
    }
    if (!is_file($path) || !@unlink($path)) {
        error_log('Không thể xóa ảnh: ' . $name);
        return false;
    }
    return true;
}
