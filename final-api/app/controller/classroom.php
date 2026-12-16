<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/classroom.php';

class ClassroomController
{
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

    public function destroy(int $id): never
    {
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

        json_response(true, 'Xóa phòng học thành công.');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    $method = require_method(['GET', 'DELETE']);
    $authFile = __DIR__ . '/../common/auth.php';
    if (!is_file($authFile)) {
        throw new ApiException(503, 'Chức năng xác thực chưa sẵn sàng.');
    }
    require_once $authFile;
    require_admin();

    $controller = new ClassroomController(new ClassroomModel(db()));
    if ($method === 'DELETE') {
        try {
            $id = positive_integer($_GET['id'] ?? null, 'id');
        } catch (ApiException) {
            $message = 'ID phòng học phải là số nguyên dương.';
            throw new ApiException(422, $message, ['id' => $message]);
        }
        $controller->destroy($id);
    }
    $controller->index($_GET);
}
