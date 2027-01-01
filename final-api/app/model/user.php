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

    public function requestPasswordReset(string $email): void
    {
        $query = $this->db->prepare(
            'UPDATE users SET reset_requested = 1, reset_requested_at = NOW() WHERE email = ? AND status = 1'
        );
        $query->execute([$email]);
    }

    public function search(string $keyword, ?int $status, bool $resetOnly, array $pagination): array
    {
        $conditions = [];
        $params = [];
        if ($keyword !== '') {
            $pattern = '%' . strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $conditions[] = "(email LIKE ? ESCAPE '!' OR name LIKE ? ESCAPE '!')";
            array_push($params, $pattern, $pattern);
        }
        if ($status !== null) {
            $conditions[] = 'status = ?';
            $params[] = $status;
        }
        if ($resetOnly) {
            $conditions[] = 'reset_requested = 1';
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

        $count = $this->db->prepare('SELECT COUNT(*) FROM users' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $query = $this->db->prepare(
            'SELECT id, email, name, avatar, status, reset_requested, created FROM users'
            . $where . ' ORDER BY created DESC, id DESC LIMIT ? OFFSET ?'
        );
        array_push($params, $pagination['per_page'], $pagination['offset']);
        foreach ($params as $index => $value) {
            $query->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $query->execute();
        return [
            'items' => $query->fetchAll(),
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $pagination['per_page'])),
            ],
        ];
    }

    public function changeStatus(int $id, int $from, int $to): bool
    {
        $query = $this->db->prepare('UPDATE users SET status = ? WHERE id = ? AND status = ?');
        $query->execute([$to, $id, $from]);
        return $query->rowCount() === 1;
    }

    public function findForUpdate(int $id): ?array
    {
        $query = $this->db->prepare('SELECT email, name, avatar FROM users WHERE id = ? FOR UPDATE');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public function borrowingState(int $id): ?string
    {
        $query = $this->db->prepare(
            'SELECT returned_date FROM transactions WHERE user_id = ? ORDER BY returned_date IS NOT NULL LIMIT 1'
        );
        $query->execute([$id]);
        $transaction = $query->fetch();
        if (!$transaction) {
            return null;
        }
        return $transaction['returned_date'] === null ? 'borrowing' : 'history';
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    }

    public function setRequestedPassword(int $id, string $passwordHash): bool
    {
        $query = $this->db->prepare(
            'UPDATE users SET password = ?, reset_requested = 0 WHERE id = ? AND reset_requested = 1'
        );
        $query->execute([$passwordHash, $id]);
        return $query->rowCount() === 1;
    }
}
