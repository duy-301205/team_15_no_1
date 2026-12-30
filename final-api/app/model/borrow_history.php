<?php
declare(strict_types=1);

class BorrowHistoryModel
{
    public function __construct(private PDO $db)
    {
    }

    public function search(string $device, string $borrower, array $paging): array
    {
        $from = ' FROM transactions t
                  JOIN devices d ON d.id=t.device_id
                  JOIN users u ON u.id=t.user_id
                  JOIN classrooms c ON c.id=t.classroom_id';
        $conditions = [];
        $params = [];
        if ($device !== '') {
            $conditions[] = '(LOCATE(?, d.code)>0 OR LOCATE(?, d.name)>0)';
            array_push($params, $device, $device);
        }
        if ($borrower !== '') {
            $conditions[] = '(LOCATE(?, u.name)>0 OR LOCATE(?, u.email)>0)';
            array_push($params, $borrower, $borrower);
        }
        if ($conditions) {
            $from .= ' WHERE ' . implode(' AND ', $conditions);
        }

        // Read count and page from the same InnoDB snapshot while other users borrow or return.
        $this->db->beginTransaction();
        try {
            $count = $this->db->prepare('SELECT COUNT(*)' . $from);
            $count->execute($params);
            $total = (int) $count->fetchColumn();
            $rows = $this->db->prepare(
                'SELECT t.id, d.code AS device_code, d.name AS device_name,
                        u.name AS borrower_name, u.email AS borrower_email,
                        c.name AS classroom_name, c.building, t.created,
                        t.start_transaction_plan, t.end_transaction_plan,
                        t.returned_date, t.borrow_note, t.return_note' . $from .
                ' ORDER BY t.id DESC LIMIT ? OFFSET ?'
            );
            foreach ($params as $i => $value) {
                $rows->bindValue($i + 1, $value, PDO::PARAM_STR);
            }
            $rows->bindValue(count($params) + 1, $paging['per_page'], PDO::PARAM_INT);
            $rows->bindValue(count($params) + 2, $paging['offset'], PDO::PARAM_INT);
            $rows->execute();
            $items = $rows->fetchAll(PDO::FETCH_ASSOC);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        return ['items' => $items, 'total' => $total, 'page' => $paging['page'], 'per_page' => $paging['per_page']];
    }
}
