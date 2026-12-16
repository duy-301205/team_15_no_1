<?php
declare(strict_types=1);

// Cho phép controller ném ngoại lệ HTTP mà không cần tự dựng JSON response ở mọi nơi gọi.
class ApiException extends RuntimeException
{
    public int $status;
    public array $errors;

    /**
     * Tạo lỗi API với HTTP status, thông báo công khai và danh sách lỗi theo từng trường (nếu có).
     */
    public function __construct(int $status, string $message, array $errors = [])
    {
        parent::__construct($message);
        $this->status = $status;
        $this->errors = $errors;
    }
}

/**
 * Cấu hình ghi log lỗi, múi giờ, xử lý ngoại lệ trả JSON và CORS.
 * Gọi hàm này một lần trước khi xử lý request hoặc gửi bất kỳ dữ liệu nào ra ngoài.
 */
function api_init(array $allowedOrigins = [
    'http://localhost:5173',
    'http://127.0.0.1:5173',
]): void {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL);
    date_default_timezone_set('Asia/Ho_Chi_Minh');

    // Trả lỗi API dưới dạng JSON; ghi log lỗi bất ngờ mà không lộ chi tiết nội bộ.
    set_exception_handler(function (Throwable $exception): void {
        if ($exception instanceof ApiException) {
            json_response(false, $exception->getMessage(), null, $exception->status, $exception->errors);
        }
        error_log((string) $exception);
        json_response(false, 'Lỗi máy chủ. Vui lòng kiểm tra cấu hình cơ sở dữ liệu và nhật ký PHP.', null, 500);
    });

    handle_cors($allowedOrigins);
}

/**
 * Gửi phản hồi JSON theo chuẩn chung và kết thúc request hiện tại.
 * Trường code khớp với HTTP status và errors luôn là một JSON object.
 */
function json_response(
    bool $success,
    string $message,
    mixed $data = null,
    int $status = 200,
    array $errors = []
): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode([
        'success' => $success,
        'code' => $status,
        'message' => $message,
        'data' => $data,
        'errors' => (object) $errors,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

/**
 * Thiết lập header CORS và từ chối origin nếu không nằm trong danh sách cho phép.
 * Kết thúc các request preflight OPTIONS với HTTP 204 và body rỗng.
 */
function handle_cors(array $allowedOrigins): void
{
    header('Vary: Origin');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        if (!in_array($origin, $allowedOrigins, true)) {
            throw new ApiException(403, 'Nguồn truy cập này không được phép.');
        }
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/**
 * Trả về phương thức HTTP của request nếu nằm trong danh sách cho phép.
 * Ngược lại, thiết lập header Allow và ném lỗi API HTTP 405.
 */
function require_method(array $allowed): string
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        throw new ApiException(405, 'Phương thức HTTP không được hỗ trợ.');
    }
    return $method;
}

/**
 * Đọc JSON object từ request body và trả về các trường dưới dạng mảng kết hợp.
 * Yêu cầu Content-Type là application/json, giới hạn tối đa 1 MB và từ chối JSON không hợp lệ
 * hoặc body không phải là một object.
 */
function read_json_body(): array
{
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($contentType !== 'application/json') {
        throw new ApiException(415, 'Vui lòng gửi yêu cầu với Content-Type: application/json.');
    }

    // Giới hạn này chỉ áp dụng cho JSON. Việc tải ảnh lên cần dùng endpoint riêng.
    $raw = file_get_contents('php://input', false, null, 0, 1048577);
    if ($raw === false || strlen($raw) > 1048576) {
        throw new ApiException(413, 'Nội dung yêu cầu vượt quá 1 MB.');
    }
    try {
        $body = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new ApiException(400, 'Dữ liệu JSON không hợp lệ.');
    }
    if (!$body instanceof stdClass) {
        throw new ApiException(400, 'Nội dung JSON phải là một đối tượng.');
    }
    return get_object_vars($body);
}
