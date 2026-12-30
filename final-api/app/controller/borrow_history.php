<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../model/borrow_history.php';
require_once __DIR__ . '/common.php';

api_init();
require_method(['GET']);
require_admin();

$paging = pagination_params($_GET + ['per_page' => 10]);
if (!in_array($paging['per_page'], [10, 20], true)) {
    throw new ApiException(422, 'Số dòng mỗi trang không hợp lệ.', ['per_page' => 'Chọn 10 hoặc 20.']);
}
$filters = [];
foreach (['device', 'borrower'] as $field) {
    $value = $_GET[$field] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 255) {
        throw new ApiException(422, 'Bộ lọc không hợp lệ.', [$field => 'Nhập tối đa 255 ký tự.']);
    }
    $filters[$field] = trim($value);
}
$history = new BorrowHistoryModel(db());
json_response(true, 'Đã tải lịch sử mượn trả.', $history->search($filters['device'], $filters['borrower'], $paging));
