<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/image_upload.php';
require_once __DIR__ . '/../model/device.php';
require_once __DIR__ . '/../model/device_type.php';
require_once __DIR__ . '/common.php';

class DeviceController
{
    public function __construct(private DeviceModel $devices, private DeviceTypeModel $types)
    {
    }

    public function types(): never
    {
        json_response(true, 'Lấy danh sách loại thiết bị thành công.', [
            'items' => $this->devices->typeOptions(),
        ]);
    }

    public function validate(array $input, array $files): never
    {
        $device = $this->validateInput($input, $files);
        json_response(true, 'Thông tin thiết bị hợp lệ.', $device);
    }

    private function validateInput(array $input, array $files): array
    {
        $errors = [];
        $id = filter_var($input['device_type_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $type = $id === false ? null : $this->types->find($id);
        if ($type === null) {
            $errors['device_type_id'] = empty($input['device_type_id'])
                ? 'Hãy chọn loại thiết bị.' : 'Loại thiết bị không hợp lệ.';
        }

        $code = $input['code'] ?? '';
        if ($code === '') {
            $errors['code'] = 'Hãy nhập mã thiết bị.';
        } elseif (!is_string($code) || strlen($code) !== 6) {
            $errors['code'] = 'Mã thiết bị phải đủ 6 ký tự.';
        } elseif (!preg_match('/\A[A-Z0-9]{6}\z/', $code)) {
            $errors['code'] = 'Mã thiết bị chỉ gồm chữ in hoa và số.';
        } elseif ($type !== null && !str_starts_with($code, $type['code'])) {
            $errors['code'] = 'Mã thiết bị phải bắt đầu bằng mã loại ' . $type['code'] . '.';
        } elseif ($this->devices->existsByCode($code)) {
            $errors['code'] = 'Mã thiết bị đã tồn tại.';
        }

        $device = ['code' => $code, 'device_type_id' => $id];
        foreach (['name' => [100, 'Hãy nhập tên thiết bị.'], 'description' => [1000, 'Hãy nhập mô tả chi tiết.']] as $key => [$limit, $required]) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                $errors[$key] = 'Nội dung phải là văn bản UTF-8 hợp lệ.';
                continue;
            }
            $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
            if ($value === '') {
                $errors[$key] = $required;
            } elseif (mb_strlen($value, 'UTF-8') > $limit) {
                $errors[$key] = "Không nhập quá {$limit} ký tự.";
            }
            $device[$key] = $value;
        }

        $flag = $input['available_flag'] ?? '1';
        if (!in_array($flag, ['0', '1'], true)) {
            $errors['available_flag'] = 'Khả dụng chỉ nhận giá trị 0 hoặc 1.';
        }
        if (array_diff_key($files, ['image' => true]) || is_array($files['image']['error'] ?? null)) {
            $errors['image'] = 'Chỉ được chọn một ảnh thiết bị.';
        } else {
            $error = validateImage($files['image'] ?? null, IMAGE_MAX_BYTES, true, 'Ảnh thiết bị');
            if ($error !== null) {
                $errors['image'] = $error;
            }
        }
        if ($errors) {
            throw new ApiException(422, 'Vui lòng kiểm tra thông tin thiết bị.', $errors);
        }
        return $device + [
            'available_flag' => (int) $flag,
            'device_type' => ['id' => $id, 'code' => $type['code'], 'name' => $type['name']],
        ];
    }

    public function suggestCode(int $typeId): never
    {
        $type = $this->types->find($typeId);
        if ($type === null) {
            throw new ApiException(404, 'Không tìm thấy loại thiết bị.');
        }

        $max = $this->devices->maxNumericSuffix($typeId) ?? 0;
        if ($max >= 9999) {
            throw new ApiException(409, 'Đã hết dải mã số gợi ý. Hãy nhập mã thiết bị thủ công.');
        }
        json_response(true, 'Lấy mã thiết bị gợi ý thành công.', [
            'device_type_id' => $typeId,
            'code' => sprintf('%s%04d', $type['code'], $max + 1),
        ]);
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    $method = require_method(['GET', 'POST']);
    require_admin();
    $controller = new DeviceController(new DeviceModel(db()), new DeviceTypeModel(db()));
    $action = $_GET['action'] ?? null;
    if ($method === 'POST' && $action === 'validate') {
        $limit = ini_parse_quantity(ini_get('post_max_size'));
        if ($limit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit) {
            throw new ApiException(413, 'Dung lượng yêu cầu quá lớn.');
        }
        $controller->validate($_POST, $_FILES);
    }
    if (($method === 'POST' && in_array($action, ['types', 'suggest-code'], true))
        || ($method === 'GET' && $action === 'validate')) {
        throw new ApiException(405, 'Phương thức không phù hợp với thao tác.');
    }
    match ($_GET['action'] ?? null) {
        'types' => $controller->types(),
        'suggest-code' => $controller->suggestCode(
            positive_integer($_GET['device_type_id'] ?? null, 'device_type_id')
        ),
        default => throw new ApiException(400, 'Thao tác thiết bị không hợp lệ.'),
    };
}
