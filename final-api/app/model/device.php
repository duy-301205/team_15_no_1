<?php
declare(strict_types=1);

class DeviceModel
{
    public function __construct(private PDO $db)
    {
    }

    public function search(string $q, array $filters, array $paging): array
    {
        $borrowed = 'EXISTS (SELECT 1 FROM transactions t WHERE t.device_id=d.id AND t.returned_date IS NULL)';
        $conditions = [];
        $params = [];
        if ($q !== '') {
            $conditions[] = '(LOCATE(?, d.code)>0 OR LOCATE(?, d.name)>0 OR LOCATE(?, d.description)>0)';
            $params = array_fill(0, 3, $q);
        }
        foreach ($filters as $field => $value) {
            $column = $field === 'borrowed' ? $borrowed : 'd.' . $field;
            $conditions[] = "$column = ?";
            $params[] = $value;
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $count = $this->db->prepare('SELECT COUNT(*) FROM devices d' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $limit = $paging['per_page'];
        $offset = $paging['offset'];
        $rows = $this->db->prepare(
            "SELECT d.id,d.code,d.name,d.device_type_id,dt.name AS type_name,d.available_flag,
                    $borrowed AS borrowed,
                    EXISTS (SELECT 1 FROM transactions t WHERE t.device_id=d.id) AS has_history,
                    (SELECT file_name FROM device_images i WHERE i.device_id=d.id ORDER BY sort_order,id LIMIT 1) AS image
             FROM devices d JOIN device_types dt ON dt.id=d.device_type_id
             $where ORDER BY d.id DESC LIMIT $limit OFFSET $offset"
        );
        $rows->execute($params);
        $items = $rows->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$item) {
            foreach (['borrowed', 'has_history', 'available_flag'] as $field) {
                $item[$field] = (bool) $item[$field];
            }
        }
        return ['items' => $items, 'total' => $total, 'page' => $paging['page'], 'per_page' => $limit];
    }

    public function findDetail(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT d.id, d.code, d.name, d.description, d.device_type_id, dt.code AS type_code,
                    dt.name AS type_name, d.available_flag,
                    EXISTS (SELECT 1 FROM transactions t WHERE t.device_id=d.id AND t.returned_date IS NULL) AS borrowed,
                    i.id AS image_id, i.file_name, i.sort_order
             FROM devices d JOIN device_types dt ON dt.id=d.device_type_id
             LEFT JOIN device_images i ON i.device_id=d.id
             WHERE d.id=? ORDER BY i.sort_order, i.id'
        );
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $device = $row;
        unset($device['image_id'], $device['file_name'], $device['sort_order']);
        $device['available_flag'] = (bool) $row['available_flag'];
        $device['borrowed'] = (bool) $row['borrowed'];
        $device['images'] = [];
        do {
            if ($row['image_id'] !== null) {
                $device['images'][] = [
                    'id' => (int) $row['image_id'],
                    'file_name' => $row['file_name'],
                    'sort_order' => (int) $row['sort_order'],
                ];
            }
        } while ($row = $statement->fetch(PDO::FETCH_ASSOC));
        return $device;
    }

    public function deleteUnused(int $id): array
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT id FROM devices WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            if (!$lock->fetchColumn()) {
                throw new ApiException(404, 'Không tìm thấy thiết bị.');
            }
            $history = $this->db->prepare('SELECT id FROM transactions WHERE device_id=? LIMIT 1 FOR UPDATE');
            $history->execute([$id]);
            if ($history->fetchColumn()) {
                throw new ApiException(409, 'Thiết bị đã có lịch sử mượn, không thể xóa. Hãy bỏ chọn Khả dụng để ngừng cho mượn.');
            }
            $images = $this->db->prepare('SELECT DISTINCT file_name FROM device_images WHERE device_id=?');
            $images->execute([$id]);
            $files = $images->fetchAll(PDO::FETCH_COLUMN);
            $this->db->prepare('DELETE FROM devices WHERE id=?')->execute([$id]);
            $this->db->commit();
            return $files;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public function imageReferenced(string $name): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM device_images WHERE file_name=? LIMIT 1');
        $statement->execute([$name]);
        return (bool) $statement->fetchColumn();
    }

    public function typeOptions(): array
    {
        return $this->db->query(
            'SELECT id, code, name FROM device_types ORDER BY code, id'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function existsByCode(string $code, ?int $exceptId = null): bool
    {
        $sql = 'SELECT 1 FROM devices WHERE code = ?';
        $args = [$code];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $args[] = $exceptId;
        }
        $statement = $this->db->prepare($sql);
        $statement->execute($args);
        return $statement->fetchColumn() !== false;
    }

    public function lockForEdit(int $id): ?array
    {
        $device = $this->db->prepare('SELECT id FROM devices WHERE id=? FOR UPDATE');
        $device->execute([$id]);
        if (!$device->fetchColumn()) {
            throw new ApiException(404, 'Không tìm thấy thiết bị.');
        }
        $loan = $this->db->prepare('SELECT id FROM transactions WHERE device_id=? AND returned_date IS NULL LIMIT 1 FOR UPDATE');
        $loan->execute([$id]);
        if ($loan->fetchColumn()) {
            throw new ApiException(409, 'Thiết bị đang được mượn, không thể sửa.');
        }
        $image = $this->db->prepare('SELECT id, file_name FROM device_images WHERE device_id=? ORDER BY sort_order, id LIMIT 1 FOR UPDATE');
        $image->execute([$id]);
        return $image->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function replaceImage(int $imageId, string $name): void
    {
        $statement = $this->db->prepare('UPDATE device_images SET file_name=? WHERE id=?');
        $statement->execute([$name, $imageId]);
    }

    public function update(int $id, array $device): void
    {
        $statement = $this->db->prepare(
            'UPDATE devices SET code=?, device_type_id=?, name=?, description=?, available_flag=? WHERE id=?'
        );
        $statement->execute([$device['code'], $device['device_type_id'], $device['name'],
            $device['description'], $device['available_flag'], $id]);
    }

    public function lockTypeForRegistration(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, code, name FROM device_types WHERE id = :id LOCK IN SHARE MODE'
        );
        $statement->execute(['id' => $id]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function maxNumericSuffix(int $typeId): ?int
    {
        $statement = $this->db->prepare(
            "SELECT MAX(CAST(SUBSTRING(code, 3) AS UNSIGNED))
             FROM devices
             WHERE device_type_id = :type_id AND SUBSTRING(code, 3) REGEXP '^[0-9]{4}$'"
        );
        $statement->execute(['type_id' => $typeId]);
        $max = $statement->fetchColumn();
        return $max === null ? null : (int) $max;
    }

    public function create(array $device): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO devices (code, device_type_id, name, description, available_flag)
             VALUES (:code, :device_type_id, :name, :description, :available_flag)'
        );
        $statement->execute([
            'code' => $device['code'],
            'device_type_id' => $device['device_type_id'],
            'name' => $device['name'],
            'description' => $device['description'],
            'available_flag' => $device['available_flag'] ?? 1,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function addImage(int $deviceId, string $fileName): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO device_images (device_id, file_name, sort_order) VALUES (:id, :file_name, 1)'
        );
        $statement->execute(['id' => $deviceId, 'file_name' => $fileName]);
    }
}
