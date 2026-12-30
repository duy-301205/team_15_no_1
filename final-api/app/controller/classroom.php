<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/classroom.php';

class ClassroomController
{
    private const AVATAR_DIRECTORY = __DIR__ . '/../../web/avatar';
    private const DUPLICATE_NAME = 'Tên phòng học đã tồn tại trong tòa nhà này.';

    public function __construct(private ClassroomModel $model)
    {
    }

    public function index(array $query): never
    {
        try {
            $keyword = search_keyword($query);
        } catch (ApiException) {
            $message = 'Từ khóa phải là chuỗi UTF-8 hợp lệ và không quá 100 ký tự.';
            throw new ApiException(422, $message, ['q' => $message]);
        }
        $building = $query['building'] ?? '';
        if (!in_array($building, ['', 'A5', 'T3', 'T4', 'T5'], true)) {
            throw new ApiException(422, 'Dữ liệu tìm kiếm không hợp lệ.', [
                'building' => 'Tòa nhà không hợp lệ.',
            ]);
        }

        $query['per_page'] ??= 10;
        try {
            $pagination = pagination_params($query);
        } catch (ApiException $error) {
            $field = array_key_first($error->errors);
            $message = match ($field) {
                'page' => 'Số trang phải là số nguyên dương.',
                'per_page' => 'Chỉ được chọn 10 hoặc 20 dòng mỗi trang.',
                default => 'Số trang không được vượt quá 1.000.000 và mỗi trang chỉ được có 10 hoặc 20 dòng.',
            };
            throw new ApiException(422, $message, [$field => $message]);
        }
        if (!in_array($pagination['per_page'], [10, 20], true)) {
            throw new ApiException(422, 'Số dòng mỗi trang không hợp lệ.', [
                'per_page' => 'Chỉ được chọn 10 hoặc 20 dòng.',
            ]);
        }

        $result = $this->model->search($keyword, $building, $pagination);
        $message = $result['pagination']['total'] === 0
            ? 'Không tìm thấy phòng học.'
            : 'Tải danh sách phòng học thành công.';
        json_response(true, $message, $result);
    }

    private function validateInput(array $input, ?array $avatar, ?int $id = null): array
    {
        $errors = [];
        $room = [];
        $fields = [
            'name' => [100, 'Hãy nhập tên phòng học.'],
            'description' => [1000, 'Hãy nhập mô tả chi tiết.'],
        ];
        foreach ($fields as $key => [$limit, $required]) {
            $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
            $value = str_replace(["\r\n", "\r"], "\n", $value);
            if ($value === '') {
                $errors[$key] = $required;
            } elseif (!mb_check_encoding($value, 'UTF-8')) {
                $errors[$key] = 'Nội dung phải là văn bản UTF-8 hợp lệ.';
            } elseif (mb_strlen($value, 'UTF-8') > $limit) {
                $errors[$key] = "Không nhập quá {$limit} ký tự.";
            }
            $room[$key] = $value;
        }

        $room['building'] = $input['building'] ?? '';
        if (!in_array($room['building'], ['A5', 'T3', 'T4', 'T5'], true)) {
            $errors['building'] = 'Hãy chọn tòa nhà.';
        } elseif (!isset($errors['name']) && $this->model->existsInBuilding($room['name'], $room['building'], $id)) {
            $errors['name'] = self::DUPLICATE_NAME;
        }

        if (($avatar['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            if ($id === null) {
                $errors['avatar'] = 'Hãy chọn avatar.';
            }
        } else {
            $helper = __DIR__ . '/../common/image_upload.php';
            if (!is_file($helper)) {
                throw new ApiException(503, 'Chức năng tải ảnh chưa sẵn sàng.');
            }
            require_once $helper;
            $imageError = validateImage($avatar);
            if ($imageError !== null) {
                $errors['avatar'] = $imageError;
            }
        }

        if ($errors) {
            throw new ApiException(422, 'Vui lòng kiểm tra thông tin phòng học.', $errors);
        }
        return $room;
    }

    public function validate(array $input, ?array $avatar): never
    {
        $room = $this->validateInput($input, $avatar);
        json_response(true, 'Thông tin phòng học hợp lệ.', $room);
    }

    public function store(array $input, ?array $avatar): never
    {
        $room = $this->validateInput($input, $avatar);
        $directory = self::AVATAR_DIRECTORY;
        $room['avatar'] = saveValidatedImage($avatar, $directory);
        try {
            $id = $this->model->create($room);
        } catch (Throwable $error) {
            deleteImage($room['avatar'], $directory);
            // Admin khác có thể đã đăng ký phòng sau bước kiểm tra trùng.
            if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062
                && str_contains($error->errorInfo[2] ?? '', 'uq_classrooms_name_building')) {
                throw new ApiException(422, 'Vui lòng kiểm tra thông tin phòng học.', [
                    'name' => self::DUPLICATE_NAME,
                ]);
            }
            throw $error;
        }
        json_response(true, 'Bạn đã đăng ký thành công phòng học.', ['id' => $id], 201);
    }

    private function cleanupAvatar(int $id, string $avatar): void
    {
        // Cleanup is best-effort once the database deletion has succeeded.
        if ($avatar !== '') {
            try {
                if (!$this->model->isAvatarInUse($avatar)) {
                    require_once __DIR__ . '/../common/image_upload.php';
                    if (!deleteImage($avatar, self::AVATAR_DIRECTORY)) {
                        error_log("Failed to remove avatar for classroom $id");
                    }
                }
            } catch (Throwable $error) {
                error_log("Avatar cleanup failed for classroom $id: " . $error->getMessage());
            }
        }
    }

    private function room(int $id): array
    {
        return $this->model->find($id) ?? throw new ApiException(404, 'Không tìm thấy phòng học.');
    }

    public function detail(int $id): never
    {
        $current = $this->room($id);
        json_response(true, 'Tải phòng học thành công.', $current + ['version' => ClassroomModel::version($current)]);
    }

    public function edit(int $id, array $input, ?array $avatar, bool $save): never
    {
        $version = ClassroomModel::version($this->room($id));
        if (isset($input['version']) && $input['version'] !== $version) {
            throw new ApiException(409, 'Phòng đã được thay đổi. Hãy tải lại trước khi sửa.');
        }
        $room = $this->validateInput($input, $avatar, $id);
        if (!$save) {
            json_response(true, 'Thông tin phòng học hợp lệ.', $room + ['version' => $version]);
        }
        $newAvatar = ($avatar['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE
            ? null : saveValidatedImage($avatar, self::AVATAR_DIRECTORY);
        try {
            $oldAvatar = $this->model->update($id, $room, $version, $newAvatar);
        } catch (Throwable $error) {
            if ($newAvatar !== null && !deleteImage($newAvatar, self::AVATAR_DIRECTORY)) {
                error_log("Failed to remove new avatar after classroom update failure: $id");
            }
            if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(422, 'Vui lòng kiểm tra thông tin phòng học.', ['name' => self::DUPLICATE_NAME]);
            }
            throw $error;
        }
        if ($oldAvatar !== null) {
            $this->cleanupAvatar($id, $oldAvatar);
        }
        json_response(true, 'Bạn đã cập nhật thành công phòng học.', ['id' => $id]);
    }

    public function destroy(int $id): never
    {
        $avatar = $this->model->find($id)['avatar'] ?? '';
        try {
            $deleted = $this->model->delete($id);
        } catch (PDOException $exception) {
            // A loan may have been recorded concurrently with the deletion.
            if (($exception->errorInfo[1] ?? null) !== 1451) {
                throw $exception;
            }
            $deleted = false;
        }

        if (!$deleted) {
            if ($this->model->hasTransactions($id)) {
                throw new ApiException(409, 'Phòng học đã có lịch sử mượn thiết bị, không thể xóa.');
            }
            if ($this->model->find($id) === null) {
                throw new ApiException(404, 'Không tìm thấy phòng học.');
            }
            throw new ApiException(409, 'Không thể xóa phòng học. Vui lòng tải lại danh sách.');
        }

        $this->cleanupAvatar($id, $avatar);
        json_response(true, 'Xóa phòng học thành công.');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    $method = require_method(['GET', 'POST', 'DELETE']);
    $authFile = __DIR__ . '/../common/auth.php';
    if (!is_file($authFile)) {
        throw new ApiException(503, 'Chức năng xác thực chưa sẵn sàng.');
    }
    require_once $authFile;
    require_admin();

    $controller = new ClassroomController(new ClassroomModel(db()));
    if ($method === 'POST') {
        // Khi vượt post_max_size, PHP bỏ cả $_POST và $_FILES trước khi chạy controller.
        $maxPostBytes = ini_parse_quantity(ini_get('post_max_size'));
        $requestBytes = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($maxPostBytes > 0 && $requestBytes > $maxPostBytes) {
            throw new ApiException(413, 'Dung lượng yêu cầu quá lớn. Vui lòng chọn ảnh nhỏ hơn và thử lại.');
        }

        $avatar = $_FILES['avatar'] ?? null;
        match ($_GET['action'] ?? null) {
            'validate-update', 'update' => $controller->edit(
                positive_integer($_GET['id'] ?? null, 'id'), $_POST, $avatar, $_GET['action'] === 'update'
            ),
            'validate' => $controller->validate($_POST, $avatar),
            'create' => $controller->store($_POST, $avatar),
            default => throw new ApiException(400, 'Thao tác đăng ký không hợp lệ.'),
        };
    }
    if ($method === 'DELETE') {
        try {
            $id = positive_integer($_GET['id'] ?? null, 'id');
        } catch (ApiException) {
            $message = 'ID phòng học phải là số nguyên dương.';
            throw new ApiException(422, $message, ['id' => $message]);
        }
        $controller->destroy($id);
    }
    if (array_key_exists('id', $_GET)) {
        $controller->detail(positive_integer($_GET['id'], 'id'));
    }
    $controller->index($_GET);
}
