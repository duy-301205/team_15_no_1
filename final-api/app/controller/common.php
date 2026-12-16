<?php
declare(strict_types=1);

function positive_integer(mixed $value, string $field): int
{
    if ((!is_int($value) && !is_string($value))
        || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        throw new ApiException(422, 'Dữ liệu đầu vào không hợp lệ.', [$field => 'Phải là số nguyên dương.']);
    }
    return (int) $value;
}

function pagination_params(array $query): array
{
    $page = positive_integer($query['page'] ?? 1, 'page');
    $perPage = positive_integer($query['per_page'] ?? 5, 'per_page');
    if ($perPage > 100 || $page > 1000000) {
        throw new ApiException(422, 'Tham số phân trang vượt quá giới hạn cho phép.', [
            'pagination' => 'page không được vượt quá 1000000; per_page không được vượt quá 100.',
        ]);
    }
    return ['page' => $page, 'per_page' => $perPage, 'offset' => ($page - 1) * $perPage];
}

function search_keyword(array $query): string
{
    $value = $query['q'] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 100) {
        throw new ApiException(422, 'Từ khóa tìm kiếm không hợp lệ.', ['q' => 'Phải là chuỗi UTF-8 hợp lệ và không vượt quá 100 ký tự.']);
    }
    return trim($value);
}

function validate_announcement(array $input): array
{
    $errors = [];
    $values = [];
    $rules = ['title' => ['Tiêu đề', 150], 'content' => ['Nội dung', 5000]];

    foreach ($rules as $field => [$label, $maxLength]) {
        $value = $input[$field] ?? '';
        if (!is_string($value)) {
            $errors[$field] = $label . ' phải là chuỗi ký tự.';
            continue;
        }
        $value = trim($value);
        if ($value === '') {
            $errors[$field] = 'Vui lòng nhập ' . mb_strtolower($label, 'UTF-8') . '.';
        } elseif (mb_strlen($value, 'UTF-8') > $maxLength) {
            $errors[$field] = $label . ' không được vượt quá ' . $maxLength . ' ký tự.';
        }
        $values[$field] = $value;
    }

    if ($errors !== []) {
        throw new ApiException(422, 'Vui lòng kiểm tra thông tin đầu vào.', $errors);
    }
    return $values;
}
