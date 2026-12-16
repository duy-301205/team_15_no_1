<?php
declare(strict_types=1);

final class AdminModel
{
    public function __construct(private PDO $db) {}

    public function findActiveByLogin(string $login): ?array
    {
        $query = $this->db->prepare(
            'SELECT id, login_id, password FROM admins WHERE login_id = ? AND actived_flag = 1'
        );
        $query->execute([$login]);
        return $query->fetch() ?: null;
    }

    public function isActive(int $id): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM admins WHERE id = ? AND actived_flag = 1');
        $query->execute([$id]);
        return (bool) $query->fetchColumn();
    }
}
