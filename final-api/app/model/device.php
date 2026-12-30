<?php
declare(strict_types=1);

class DeviceModel
{
    public function __construct(private PDO $db)
    {
    }

    public function typeOptions(): array
    {
        return $this->db->query(
            'SELECT id, code, name FROM device_types ORDER BY code, id'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function existsByCode(string $code): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM devices WHERE code = :code');
        $statement->execute(['code' => $code]);
        return $statement->fetchColumn() !== false;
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
