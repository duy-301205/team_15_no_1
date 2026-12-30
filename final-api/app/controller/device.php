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
    private const IMAGE_DIRECTORY = __DIR__ . '/../../web/device';

    private DeviceModel $devices;
    private DeviceTypeModel $types;

    public function __construct(private PDO $db)
    {
        $this->devices = new DeviceModel($db);
        $this->types = new DeviceTypeModel($db);
    }

    public function detail(int $id): never
    {
        json_response(true, 'Đã tải thông tin thiết bị.', $this->editableDevice($id));
    }

    private function editableDevice(int $id): array
    {
        $device = $this->devices->findDetail($id);
        if ($device === null) {
            throw new ApiException(404, 'Không tìm thấy thiết bị.');
        }
        if ($device['borrowed']) {
            throw new ApiException(409, 'Thiết bị đang được mượn, không thể sửa.');
        }
        return $device;
    }

    public function index(array $query): never
    {
        $paging = pagination_params($query + ['per_page' => 10]);
        if (!in_array($paging['per_page'], [10, 20], true)) {
            throw new ApiException(422, 'Chỉ hỗ trợ 10 hoặc 20 dòng mỗi trang.');
        }
        $filters = [];
        if (isset($query['device_type_id'])) {
            $filters['device_type_id'] = positive_integer($query['device_type_id'], 'device_type_id');
        }
        foreach (['borrowed', 'available_flag'] as $field) {
            if (isset($query[$field])) {
                if (!in_array($query[$field], ['0', '1'], true)) {
                    throw new ApiException(422, 'Bộ lọc không hợp lệ.', [$field => 'Chỉ nhận 0 hoặc 1.']);
                }
                $filters[$field] = (int) $query[$field];
            }
        }
        json_response(true, 'Đã tải danh sách thiết bị.', $this->devices->search(search_keyword($query), $filters, $paging));
    }

    public function delete(int $id): never
    {
        foreach ($this->devices->deleteUnused($id) as $file) {
            $this->cleanUnusedImage($id, $file);
        }
        json_response(true, 'Đã xóa thiết bị.', ['id' => $id]);
    }

    private function cleanUnusedImage(int $id, string $file): void
    {
        try {
            if (!$this->devices->imageReferenced($file) && !deleteImage($file, self::IMAGE_DIRECTORY)) {
                error_log("Không thể dọn ảnh thiết bị $id: $file");
            }
        } catch (Throwable $error) {
            error_log("Lỗi dọn ảnh thiết bị $id: " . $error->getMessage());
        }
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

    public function create(array $input, array $files): never
    {
        $device = $this->validateInput($input, $files);
        $fileName = null;
        $this->db->beginTransaction();
        try {
            $type = $this->devices->lockTypeForRegistration($device['device_type_id']);
            if ($type === null || !str_starts_with($device['code'], $type['code'])) {
                throw new ApiException(422, 'Vui lòng kiểm tra lại loại thiết bị.', [
                    'device_type_id' => 'Loại thiết bị đã thay đổi. Hãy chọn lại loại thiết bị.',
                ]);
            }
            $device['device_type'] = $type;
            try {
                $id = $this->devices->create($device);
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? null) === 1062) {
                    throw new ApiException(422, 'Vui lòng kiểm tra thông tin thiết bị.', [
                        'code' => 'Mã thiết bị đã tồn tại.',
                    ]);
                }
                throw $error;
            }
            $fileName = saveValidatedImage($files['image'], self::IMAGE_DIRECTORY);
            $this->devices->addImage($id, $fileName);
        } catch (Throwable $error) {
            try {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
            } finally {
                if ($fileName !== null && !deleteImage($fileName, self::IMAGE_DIRECTORY)) {
                    error_log("Không thể dọn ảnh thiết bị sau rollback: $fileName");
                }
            }
            throw $error;
        }

        try {
            $this->db->commit();
        } catch (Throwable $error) {
            // A lost commit acknowledgement does not imply that the transaction failed.
            $rolledBack = false;
            try {
                $rolledBack = $this->db->inTransaction() && $this->db->rollBack();
            } catch (Throwable $rollbackError) {
                error_log("Không xác minh được rollback thiết bị id=$id: " . $rollbackError->getMessage());
            }
            if ($rolledBack) {
                if (!deleteImage($fileName, self::IMAGE_DIRECTORY)) {
                    error_log("Không thể dọn ảnh thiết bị sau rollback: $fileName");
                }
                throw $error;
            }
            error_log("Cần đối chiếu kết quả commit thiết bị id=$id, ảnh=$fileName: " . $error->getMessage());
            throw new ApiException(503, 'Chưa xác nhận được kết quả lưu. Hãy kiểm tra mã thiết bị trước khi thử lại.');
        }
        json_response(true, 'Bạn đã đăng ký thành công thiết bị.', $device + [
            'id' => $id, 'file_name' => $fileName,
        ], 201);
    }

    public function validateUpdate(int $id, array $input, array $files): never
    {
        $current = $this->editableDevice($id);
        $device = $this->validateInput($input, $files, $id, imageRequired: !$current['images']);
        json_response(true, 'Thông tin thiết bị hợp lệ.', $device + ['id' => $id, 'images' => $current['images']]);
    }

    public function update(int $id, array $input, array $files): never
    {
        $newFile = null;
        $committing = false;
        $this->db->beginTransaction();
        try {
            $cover = $this->devices->lockForEdit($id);
            $device = $this->validateInput($input, $files, $id, true, $cover === null);
            $this->devices->update($id, $device);
            if (($files['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $newFile = saveValidatedImage($files['image'], self::IMAGE_DIRECTORY);
                if ($cover === null) {
                    $this->devices->addImage($id, $newFile);
                } else {
                    $this->devices->replaceImage((int) $cover['id'], $newFile);
                }
            }
            $committing = true;
            $this->db->commit();
        } catch (Throwable $error) {
            try {
                $rolledBack = $this->db->inTransaction() && $this->db->rollBack();
            } catch (Throwable $rollbackError) {
                $rolledBack = false;
                error_log("Lỗi rollback thiết bị $id: " . $rollbackError->getMessage());
            }
            if ($newFile !== null && $rolledBack) {
                $this->cleanUnusedImage($id, $newFile);
            } elseif ($newFile !== null) {
                error_log("Cần đối chiếu ảnh thiết bị $id: $newFile");
            }
            if ($committing && !$rolledBack) {
                throw new ApiException(503, 'Chưa xác nhận được kết quả lưu. Hãy tải lại thiết bị.');
            }
            if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(422, 'Vui lòng kiểm tra mã thiết bị.', ['code' => 'Mã thiết bị đã tồn tại.']);
            }
            if ($error instanceof PDOException && in_array($error->errorInfo[1] ?? null, [1205, 1213], true)) {
                throw new ApiException(409, 'Có thao tác đồng thời. Hãy tải lại thiết bị trước khi thử lại.');
            }
            throw $error;
        }
        if ($newFile !== null && $cover !== null) {
            $this->cleanUnusedImage($id, $cover['file_name']);
        }
        json_response(true, 'Đã cập nhật thông tin thiết bị.', ['id' => $id]);
    }

    private function validateInput(array $input, array $files, ?int $editingId = null, bool $lockType = false, bool $imageRequired = true): array
    {
        $errors = [];
        $id = filter_var($input['device_type_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $type = $id === false ? null : ($lockType ? $this->devices->lockTypeForRegistration($id) : $this->types->find($id));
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
        } elseif ($this->devices->existsByCode($code, $editingId)) {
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

        $flag = $input['available_flag'] ?? ($editingId === null ? '1' : null);
        if (!in_array($flag, ['0', '1'], true)) {
            $errors['available_flag'] = 'Khả dụng chỉ nhận giá trị 0 hoặc 1.';
        }
        if (array_diff_key($files, ['image' => true]) || is_array($files['image']['error'] ?? null)) {
            $errors['image'] = 'Chỉ được chọn một ảnh thiết bị.';
        } else {
            $error = validateImage($files['image'] ?? null, IMAGE_MAX_BYTES, $imageRequired, 'Ảnh thiết bị');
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
    $method = require_method(['GET', 'POST', 'DELETE']);
    require_admin();
    $controller = new DeviceController(db());
    $action = $_GET['action'] ?? null;
    if ($method === 'DELETE') {
        if ($action !== null) {
            throw new ApiException(405, 'Phương thức không phù hợp với thao tác.');
        }
        $controller->delete(positive_integer($_GET['id'] ?? null, 'id'));
    }
    if ($method === 'GET' && $action === null) {
        if (array_key_exists('id', $_GET)) {
            $controller->detail(positive_integer($_GET['id'], 'id'));
        }
        $controller->index($_GET);
    }
    $formActions = ['validate', 'create', 'validate-update', 'update'];
    if ($method === 'POST' && in_array($action, $formActions, true)) {
        if (str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
            // Set by the private upstream's HTTP ingress before PHP collapses duplicate keys.
            match ($_SERVER['HTTP_X_NO9_UPLOAD_CHECK'] ?? '') {
                'checked' => null,
                'multiple' => throw new ApiException(422, 'Chỉ được chọn một ảnh thiết bị.', [
                    'image' => 'Chỉ được chọn một ảnh thiết bị.',
                ]),
                'invalid' => throw new ApiException(422, 'Dữ liệu ảnh không hợp lệ.', [
                    'image' => 'Không đọc được dữ liệu ảnh.',
                ]),
                'too-large' => throw new ApiException(413, 'Dung lượng yêu cầu quá lớn.'),
                default => throw new ApiException(503, 'Cổng tiếp nhận ảnh thiết bị chưa được cấu hình.'),
            };
        }
        $limit = ini_parse_quantity(ini_get('post_max_size'));
        if ($limit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit) {
            throw new ApiException(413, 'Dung lượng yêu cầu quá lớn.');
        }
        if ($action === 'validate') {
            $controller->validate($_POST, $_FILES);
        }
        if ($action === 'validate-update' || $action === 'update') {
            $id = positive_integer($_GET['id'] ?? null, 'id');
            if ($action === 'validate-update') {
                $controller->validateUpdate($id, $_POST, $_FILES);
            }
            $controller->update($id, $_POST, $_FILES);
        }
        $controller->create($_POST, $_FILES);
    }
    if (($method === 'POST' && in_array($action, ['types', 'suggest-code'], true))
        || ($method === 'GET' && in_array($action, $formActions, true))) {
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
