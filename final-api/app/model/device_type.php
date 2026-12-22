<?php
declare(strict_types=1);

class DeviceTypeModel
{
    public function __construct(private PDO $db)
    {
    }

    // Search and list device types.
    public function search(string $keyword, array $pagination): array
    {
        $where = '';
        $params = [];

        if ($keyword !== '') {
            $pattern = '%' . strtr($keyword, [
                '!' => '!!',
                '%' => '!%',
                '_' => '!_',
            ]) . '%';

            $where = " WHERE code LIKE :code ESCAPE '!'
                      OR name LIKE :name ESCAPE '!'";
            $params = [
                'code' => $pattern,
                'name' => $pattern,
            ];
        }

        $count = $this->db->prepare(
            'SELECT COUNT(*) FROM device_types' . $where
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $statement = $this->db->prepare(
            'SELECT id, code, name, max_hours, description
             FROM device_types'
            . $where .
            ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
        );

        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }

        $statement->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();

        $items = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as $index => $item) {
            $items[$index]['id'] = (int) $item['id'];
            $items[$index]['max_hours'] = (int) $item['max_hours'];
        }

        return [
            'items' => $items,
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
                'total_pages' => max(
                    1,
                    (int) ceil($total / $pagination['per_page'])
                ),
            ],
        ];
    }

    // Find a device type by ID.
    public function find(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, code, name, max_hours, description
             FROM device_types
             WHERE id = :id'
        );

        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['max_hours'] = (int) $row['max_hours'];

        return $row;
    }

    // Check whether a device type is being used.
    public function hasDevices(int $id): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1
             FROM devices
             WHERE device_type_id = :id
             LIMIT 1'
        );

        $statement->execute(['id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    // Delete a device type only when no device uses it.
    public function delete(int $id): bool
    {
        $statement = $this->db->prepare(
            'DELETE FROM device_types
             WHERE id = :id
             AND NOT EXISTS (
                 SELECT 1
                 FROM devices
                 WHERE devices.device_type_id = device_types.id
             )'
        );

        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    // Check whether a code already exists.
    public function existsByCode(string $code): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1
             FROM device_types
             WHERE code = :code
             LIMIT 1'
        );

        $statement->execute(['code' => $code]);

        return $statement->fetchColumn() !== false;
    }

    // Check whether a name already exists.
    public function existsByName(string $name): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1
             FROM device_types
             WHERE name = :name
             LIMIT 1'
        );

        $statement->execute(['name' => $name]);

        return $statement->fetchColumn() !== false;
    }

    // Check whether a code belongs to another device type.
    public function existsByCodeExceptId(string $code, int $id): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1
             FROM device_types
             WHERE code = :code
             AND id <> :id
             LIMIT 1'
        );

        $statement->execute([
            'code' => $code,
            'id' => $id,
        ]);

        return $statement->fetchColumn() !== false;
    }

    // Check whether a name belongs to another device type.
    public function existsByNameExceptId(string $name, int $id): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1
             FROM device_types
             WHERE name = :name
             AND id <> :id
             LIMIT 1'
        );

        $statement->execute([
            'name' => $name,
            'id' => $id,
        ]);

        return $statement->fetchColumn() !== false;
    }

    // Update a device type.
    // Returns false if the device type no longer exists.
    // Prevents changing the code while devices are being assigned.
    public function update(array $data): bool
    {
        $this->db->beginTransaction();

        try {
            // Lock the device type row before checking device usage.
            $lock = $this->db->prepare(
                'SELECT id, code
                 FROM device_types
                 WHERE id = :id
                 FOR UPDATE'
            );
            $lock->execute(['id' => $data['id']]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);

            if ($current === false) {
                $this->db->commit();
                return false;
            }

            // Check usage after acquiring the lock.
            if ($data['code'] !== $current['code']) {
                $usage = $this->db->prepare(
                    'SELECT 1
                     FROM devices
                     WHERE device_type_id = :id
                     LIMIT 1'
                );
                $usage->execute(['id' => $data['id']]);

                if ($usage->fetchColumn() !== false) {
                    throw new DomainException('DEVICE_TYPE_IN_USE');
                }
            }

            $statement = $this->db->prepare(
                'UPDATE device_types
                 SET code = :code,
                     name = :name,
                     max_hours = :max_hours,
                     description = :description
                 WHERE id = :id'
            );

            $statement->execute([
                'id' => $data['id'],
                'code' => $data['code'],
                'name' => $data['name'],
                'max_hours' => $data['max_hours'],
                'description' => $data['description'],
            ]);

            $this->db->commit();

            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    // Create a new device type.
    public function create(array $data): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO device_types (code, name, max_hours, description)
             VALUES (:code, :name, :max_hours, :description)'
        );

        $statement->execute([
            'code' => $data['code'],
            'name' => $data['name'],
            'max_hours' => $data['max_hours'],
            'description' => $data['description'],
        ]);

        return (int) $this->db->lastInsertId();
    }
}
