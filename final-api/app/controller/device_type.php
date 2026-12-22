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
            'Device type list retrieved successfully.',
            $result
        );
    }

    // Register a new device type.
    public function store(): never
    {
        $input = read_json_body();

        $code = $input['code'] ?? null;
        $name = $input['name'] ?? null;
        $maxHours = $input['max_hours'] ?? 8;
        $description = $input['description'] ?? '';

        $errors = [];

        if (!is_string($code) || preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            $errors['code'] = 'Code must contain exactly two uppercase letters.';
        }

        if (!is_string($name)) {
            $errors['name'] = 'Name is required.';
        } else {
            $name = trim($name);

            if ($name === '') {
                $errors['name'] = 'Name is required.';
            } elseif (mb_strlen($name, 'UTF-8') > 50) {
                $errors['name'] = 'Name must not exceed 50 characters.';
            }
        }

        if (!is_int($maxHours) || $maxHours < 1 || $maxHours > 168) {
            $errors['max_hours'] = 'Maximum borrow hours must be an integer from 1 to 168.';
        }

        if (!is_string($description)) {
            $errors['description'] = 'Description must be text.';
        } elseif (mb_strlen($description, 'UTF-8') > 500) {
            $errors['description'] = 'Description must not exceed 500 characters.';
        }

        if ($errors !== []) {
            throw new ApiException(422, 'Invalid device type information.', $errors);
        }

        if ($this->model->existsByCode($code)) {
            throw new ApiException(409, 'Device type code already exists.', [
                'code' => 'This code is already in use.',
            ]);
        }

        if ($this->model->existsByName($name)) {
            throw new ApiException(409, 'Device type name already exists.', [
                'name' => 'This name is already in use.',
            ]);
        }

        try {
            $id = $this->model->create([
                'code' => $code,
                'name' => $name,
                'max_hours' => $maxHours,
                'description' => $description === '' ? null : $description,
            ]);
        } catch (PDOException $exception) {
            // Handle a duplicate created by a concurrent request.
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new ApiException(409, 'Device type code or name already exists.');
            }

            throw $exception;
        }

        json_response(
            true,
            'Device type registered successfully.',
            ['id' => $id],
            201
        );
    }

    // Delete a device type.
    public function destroy(int $id): never
    {
        $deviceType = $this->model->find($id);

        if ($deviceType === null) {
            throw new ApiException(404, 'Device type not found.');
        }

        if ($this->model->hasDevices($id)) {
            throw new ApiException(
                409,
                'Cannot delete this device type because devices are still using it.'
            );
        }

        try {
            if (!$this->model->delete($id)) {
                throw new ApiException(
                    409,
                    'Unable to delete this device type. It may already have been deleted or is in use.'
                );
            }
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new ApiException(
                    409,
                    'Cannot delete this device type because devices are still using it.'
                );
            }

            throw $exception;
        }

        json_response(true, 'Device type deleted successfully.');
    }
}

// API entry point.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    api_init();

    $method = require_method(['GET', 'POST', 'DELETE']);

    require_admin();

    $controller = new DeviceTypeController(
        new DeviceTypeModel(db())
    );

    if ($method === 'GET') {
        $controller->index();
    }

    if ($method === 'POST') {
        $controller->store();
    }

    if ($method === 'DELETE') {
        $id = positive_integer($_GET['id'] ?? null, 'id');
        $controller->destroy($id);
    }
}
