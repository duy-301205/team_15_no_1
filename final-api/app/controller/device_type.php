<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../model/device_type.php';
require_once __DIR__ . '/common.php';

class DeviceTypeController
{
    public function __construct(
        private DeviceTypeModel $model
    ) {
    }

    // Search and list device types.
    public function index(): never
    {
        $keyword = search_keyword($_GET);
        $pagination = pagination_params($_GET);

        $result = $this->model->search($keyword, $pagination);

        json_response(
            true,
            'Lấy danh sách loại thiết bị thành công.',
            $result
        );
    }

    // Get a device type by ID.
    public function show(int $id): never
    {
        $deviceType = $this->model->find($id);

        if ($deviceType === null) {
            throw new ApiException(404, 'Không tìm thấy loại thiết bị.');
        }

        json_response(
            true,
            'Lấy thông tin loại thiết bị thành công.',
            $deviceType
        );
    }

    // Register a new device type.
    public function store(): never
    {
        $input = read_json_body();

        $code = $input['code'] ?? null;
        $name = $input['name'] ?? null;
        $maxHours = $input['max_hours'] ?? null;
        $description = $input['description'] ?? '';

        $errors = [];

        // Validate device type code.
        if (!is_string($code) || preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            $errors['code'] = 'Mã loại thiết bị phải gồm đúng 2 chữ cái in hoa.';
        }

        // Validate device type name.
        if (!is_string($name)) {
            $errors['name'] = 'Tên loại thiết bị là bắt buộc.';
        } else {
            $name = trim($name);

            if ($name === '') {
                $errors['name'] = 'Tên loại thiết bị là bắt buộc.';
            } elseif (mb_strlen($name, 'UTF-8') > 50) {
                $errors['name'] = 'Tên loại thiết bị không được vượt quá 50 ký tự.';
            }
        }

        // max_hours is required and must be an integer from 1 to 168.
        if (!is_int($maxHours) || $maxHours < 1 || $maxHours > 168) {
            $errors['max_hours'] = 'Số giờ mượn tối đa phải là số nguyên từ 1 đến 168.';
        }

        // Validate description.
        if (!is_string($description)) {
            $errors['description'] = 'Mô tả phải là văn bản.';
        } elseif (mb_strlen($description, 'UTF-8') > 500) {
            $errors['description'] = 'Mô tả không được vượt quá 500 ký tự.';
        }

        if ($errors !== []) {
            throw new ApiException(
                422,
                'Thông tin loại thiết bị không hợp lệ.',
                $errors
            );
        }

        // Check duplicate code.
        if ($this->model->existsByCode($code)) {
            throw new ApiException(
                409,
                'Mã loại thiết bị đã tồn tại.',
                [
                    'code' => 'Mã này đã được sử dụng.',
                ]
            );
        }

        // Check duplicate name.
        if ($this->model->existsByName($name)) {
            throw new ApiException(
                409,
                'Tên loại thiết bị đã tồn tại.',
                [
                    'name' => 'Tên này đã được sử dụng.',
                ]
            );
        }

        try {
            $id = $this->model->create([
                'code' => $code,
                'name' => $name,
                'max_hours' => $maxHours,
                'description' => $description === '' ? null : $description,
            ]);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(
                    409,
                    'Mã hoặc tên loại thiết bị đã tồn tại.'
                );
            }

            throw $exception;
        }

        json_response(
            true,
            'Đăng ký loại thiết bị thành công.',
            ['id' => $id],
            201
        );
    }

    // Update an existing device type.
    public function update(int $id): never
    {
        if ($this->model->find($id) === null) {
            throw new ApiException(404, 'Không tìm thấy loại thiết bị.');
        }

        $input = read_json_body();

        $code = $input['code'] ?? null;
        $name = $input['name'] ?? null;
        $maxHours = $input['max_hours'] ?? null;
        $description = $input['description'] ?? '';

        $errors = [];

        if (!is_string($code) || preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            $errors['code'] = 'Mã loại thiết bị phải gồm đúng 2 chữ cái in hoa.';
        }

        if (!is_string($name)) {
            $errors['name'] = 'Tên loại thiết bị là bắt buộc.';
        } else {
            $name = trim($name);

            if ($name === '') {
                $errors['name'] = 'Tên loại thiết bị là bắt buộc.';
            } elseif (mb_strlen($name, 'UTF-8') > 50) {
                $errors['name'] = 'Tên loại thiết bị không được vượt quá 50 ký tự.';
            }
        }

        if (!is_int($maxHours) || $maxHours < 1 || $maxHours > 168) {
            $errors['max_hours'] = 'Số giờ mượn tối đa phải là số nguyên từ 1 đến 168.';
        }

        if (!is_string($description)) {
            $errors['description'] = 'Mô tả phải là văn bản.';
        } elseif (mb_strlen($description, 'UTF-8') > 500) {
            $errors['description'] = 'Mô tả không được vượt quá 500 ký tự.';
        }

        if ($errors !== []) {
            throw new ApiException(
                422,
                'Thông tin loại thiết bị không hợp lệ.',
                $errors
            );
        }

        $pdo = db();
        $startedTransaction = !$pdo->inTransaction();

        try {
            if ($startedTransaction) {
                $pdo->beginTransaction();
            }

            // Lock the row first so fk_devices_type blocks concurrent device assignments until commit/rollback.
            $lockStatement = $pdo->prepare(
                'SELECT id, code, name, max_hours, description
                 FROM device_types
                 WHERE id = :id
                 FOR UPDATE'
            );
            $lockStatement->execute(['id' => $id]);
            $deviceType = $lockStatement->fetch(PDO::FETCH_ASSOC);

            if ($deviceType === false) {
                throw new ApiException(
                    404,
                    'Loại thiết bị không còn tồn tại hoặc đã bị xóa.'
                );
            }

            if ($code !== $deviceType['code'] && $this->model->hasDevices($id)) {
                throw new ApiException(
                    409,
                    'Không thể thay đổi mã vì đã có thiết bị sử dụng loại thiết bị này.',
                    [
                        'code' => 'Không thể thay đổi mã khi loại thiết bị đang được sử dụng.',
                    ]
                );
            }

            if ($this->model->existsByCodeExceptId($code, $id)) {
                throw new ApiException(409, 'Mã loại thiết bị đã tồn tại.', [
                    'code' => 'Mã này đã được sử dụng.',
                ]);
            }

            if ($this->model->existsByNameExceptId($name, $id)) {
                throw new ApiException(409, 'Tên loại thiết bị đã tồn tại.', [
                    'name' => 'Tên này đã được sử dụng.',
                ]);
            }

            $updated = $this->model->update([
                'id' => $id,
                'code' => $code,
                'name' => $name,
                'max_hours' => $maxHours,
                'description' => $description === '' ? null : $description,
            ]);

            if (!$updated) {
                throw new ApiException(
                    404,
                    'Loại thiết bị không còn tồn tại hoặc đã bị xóa.'
                );
            }

            if ($startedTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($exception instanceof PDOException && ($exception->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(
                    409,
                    'Mã hoặc tên loại thiết bị đã tồn tại.'
                );
            }

            throw $exception;
        }

        // Keep json_response() outside the transaction because it exits (: never).
        json_response(
            true,
            'Cập nhật loại thiết bị thành công.',
            ['id' => $id]
        );
    }

    // Delete a device type.
    public function destroy(int $id): never
    {
        $deviceType = $this->model->find($id);

        if ($deviceType === null) {
            throw new ApiException(404, 'Không tìm thấy loại thiết bị.');
        }

        if ($this->model->hasDevices($id)) {
            throw new ApiException(
                409,
                'Không thể xóa loại thiết bị vì vẫn còn thiết bị đang sử dụng.'
            );
        }

        try {
            if (!$this->model->delete($id)) {
                throw new ApiException(
                    409,
                    'Không thể xóa loại thiết bị. Có thể thiết bị đã bị xóa hoặc đang được sử dụng.'
                );
            }
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new ApiException(
                    409,
                    'Không thể xóa loại thiết bị vì vẫn còn thiết bị đang sử dụng.'
                );
            }

            throw $exception;
        }

        json_response(
            true,
            'Xóa loại thiết bị thành công.'
        );
    }
}

// API entry point.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    api_init();

    $method = require_method(['GET', 'POST', 'PUT', 'DELETE']);

    require_admin();

    $controller = new DeviceTypeController(
        new DeviceTypeModel(db())
    );

    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            $id = positive_integer($_GET['id'], 'id');
            $controller->show($id);
        }

        $controller->index();
    }

    if ($method === 'POST') {
        $controller->store();
    }

    if ($method === 'PUT') {
        $id = positive_integer($_GET['id'] ?? null, 'id');
        $controller->update($id);
    }

    if ($method === 'DELETE') {
        $id = positive_integer($_GET['id'] ?? null, 'id');
        $controller->destroy($id);
    }
}