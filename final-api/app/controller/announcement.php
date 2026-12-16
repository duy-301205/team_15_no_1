<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/announcement.php';

class AnnouncementController
{
    private AnnouncementModel $model;

    public function __construct(AnnouncementModel $model)
    {
        $this->model = $model;
    }

    public function index(array $query): void
    {
        $keyword = search_keyword($query);
        $pagination = pagination_params($query);
        json_response(true, 'Tải danh sách thành công.', $this->model->search($keyword, $pagination));
    }

    public function show(int $id): void
    {
        $item = $this->model->find($id);
        if ($item === null) {
            throw new ApiException(404, 'Không tìm thấy thông báo.');
        }
        json_response(true, 'Tải thông báo thành công.', $item);
    }

    public function store(array $input): void
    {
        $data = validate_announcement($input);
        json_response(true, 'Tạo thông báo thành công.', $this->model->create($data), 201);
    }

    public function update(int $id, array $input): void
    {
        $data = validate_announcement($input);
        $item = $this->model->update($id, $data);
        if ($item === null) {
            throw new ApiException(404, 'Không tìm thấy thông báo.');
        }
        json_response(true, 'Cập nhật thông báo thành công.', $item);
    }

    public function destroy(int $id): void
    {
        if (!$this->model->delete($id)) {
            throw new ApiException(404, 'Không tìm thấy thông báo.');
        }
        json_response(true, 'Xóa thông báo thành công.');
    }
}

// Chạy từ thư mục final-api: php -S 127.0.0.1:8000
// Endpoint mẫu: /app/controller/announcement.php
// Chỉ thực thi request khi controller này được gọi trực tiếp.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    $method = require_method(['GET', 'POST', 'PUT', 'DELETE']);
    $id = isset($_GET['id']) ? positive_integer($_GET['id'], 'id') : null;
    if (in_array($method, ['PUT', 'DELETE'], true) && $id === null) {
        throw new ApiException(422, 'Thiếu mã thông báo.', ['id' => 'Vui lòng cung cấp ID.']);
    }
    if ($method === 'POST' && $id !== null) {
        throw new ApiException(400, 'Thao tác tạo thông báo không nhận tham số ID.');
    }

    $controller = new AnnouncementController(new AnnouncementModel(db()));
    switch ($method) {
        case 'GET':
            $id === null ? $controller->index($_GET) : $controller->show($id);
            break;
        case 'POST':
            $controller->store(read_json_body());
            break;
        case 'PUT':
            $controller->update($id, read_json_body());
            break;
        case 'DELETE':
            $controller->destroy($id);
            break;
    }
}
