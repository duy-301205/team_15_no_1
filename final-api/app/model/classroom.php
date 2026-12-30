<?php
declare(strict_types=1);

class ClassroomModel
{
    public function __construct(private PDO $db)
    {
    }

    // Pagination is validated by the controller via pagination_params().
    public function search(string $keyword, string $building, array $pagination): array
    {
        $conditions = [];
        $params = [];
        if ($building !== '') {
            $conditions[] = 'building = :building';
            $params['building'] = $building;
        }
        if ($keyword !== '') {
            $pattern = '%' . strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $conditions[] = "(name LIKE :name ESCAPE '!' OR description LIKE :description ESCAPE '!')";
            $params['name'] = $pattern;
            $params['description'] = $pattern;
        }

        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $count = $this->db->prepare('SELECT COUNT(*) FROM classrooms' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $statement = $this->db->prepare(
            'SELECT id, name, building, description FROM classrooms'
            . $where . ' ORDER BY id DESC LIMIT :limit OFFSET :offset'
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
        }

        return [
            'items' => $items,
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $pagination['per_page'])),
            ],
        ];
    }

    public function find(int $id, bool $lock = false): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, name, building, description, avatar FROM classrooms WHERE id = :id' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        return $row;
    }

    public function existsInBuilding(string $name, string $building, ?int $exceptId = null): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM classrooms WHERE name = :name AND building = :building'
            . ($exceptId === null ? '' : ' AND id <> :except_id') . ' LIMIT 1'
        );
        $params = ['name' => $name, 'building' => $building];
        if ($exceptId !== null) {
            $params['except_id'] = $exceptId;
        }
        $statement->execute($params);
        return $statement->fetchColumn() !== false;
    }

    public function create(array $data): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO classrooms (name, building, description, avatar) '
            . 'VALUES (:name, :building, :description, :avatar)'
        );
        $statement->execute([
            'name' => $data['name'],
            'building' => $data['building'],
            'description' => $data['description'],
            'avatar' => $data['avatar'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $room, string $expectedVersion, ?string $avatar): ?string
    {
        $this->db->beginTransaction();
        try {
            $current = $this->find($id, true);
            if ($current === null) {
                throw new ApiException(404, 'Không tìm thấy phòng học.');
            }
            if (self::version($current) !== $expectedVersion) {
                throw new ApiException(409, 'Phòng đã được thay đổi. Hãy tải lại trước khi sửa.');
            }
            $statement = $this->db->prepare(
                'UPDATE classrooms SET name = :name, building = :building, description = :description, '
                . 'avatar = :avatar WHERE id = :id'
            );
            $statement->execute($room + ['avatar' => $avatar ?? $current['avatar'], 'id' => $id]);
            $this->db->commit();
            return $avatar === null ? null : $current['avatar'];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    public static function version(array $room): string
    {
        return hash('sha256', serialize($room));
    }

    public function hasTransactions(int $id): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM transactions WHERE classroom_id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        return $statement->fetchColumn() !== false;
    }

    // Include returned loans. The foreign key also protects against concurrent inserts.
    public function delete(int $id): bool
    {
        $statement = $this->db->prepare(
            'DELETE FROM classrooms WHERE id = :id'
            . ' AND NOT EXISTS (SELECT 1 FROM transactions WHERE classroom_id = classrooms.id)'
        );
        $statement->execute(['id' => $id]);
        return $statement->rowCount() > 0;
    }

    public function isAvatarInUse(string $name): bool
    {
        $statement = $this->db->prepare(
            'SELECT EXISTS (SELECT 1 FROM classrooms WHERE avatar = ?)'
            . ' OR EXISTS (SELECT 1 FROM users WHERE avatar = ?)'
            . ' OR EXISTS (SELECT 1 FROM device_images WHERE file_name = ?)'
            . ' OR EXISTS (SELECT 1 FROM transaction_images WHERE file_name = ?)'
        );
        $statement->execute([$name, $name, $name, $name]);
        return (bool) $statement->fetchColumn();
    }
}
