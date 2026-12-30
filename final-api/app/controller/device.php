<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/db.php';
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
    require_method(['GET']);
    require_admin();
    $controller = new DeviceController(new DeviceModel(db()), new DeviceTypeModel(db()));
    match ($_GET['action'] ?? null) {
        'types' => $controller->types(),
        'suggest-code' => $controller->suggestCode(
            positive_integer($_GET['device_type_id'] ?? null, 'device_type_id')
        ),
        default => throw new ApiException(400, 'Thao tác thiết bị không hợp lệ.'),
    };
}
