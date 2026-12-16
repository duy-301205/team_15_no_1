<?php
declare(strict_types=1);

final class UserModel
{
    public function __construct(private PDO $db) {}

    public function findByEmail(string $email): ?array
    {
        $query = $this->db->prepare(
            'SELECT id, email, name, avatar, password, status FROM users WHERE email = ?'
        );
        $query->execute([$email]);
        return $query->fetch() ?: null;
    }

    public function isActive(int $id): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM users WHERE id = ? AND status = 1');
        $query->execute([$id]);
        return (bool) $query->fetchColumn();
    }

    public function recordLogin(int $id): void
    {
        $query = $this->db->prepare('UPDATE users SET last_login = NOW() WHERE id = ?');
        $query->execute([$id]);
    }
}
