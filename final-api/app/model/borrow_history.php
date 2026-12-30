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
            $items = $this->withImages($rows->fetchAll(PDO::FETCH_ASSOC));
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        return ['items' => $items, 'total' => $total, 'page' => $paging['page'], 'per_page' => $paging['per_page']];
    }

    private function withImages(array $items): array
    {
        if (!$items) {
            return [];
        }
        $ids = array_column($items, 'id');
        $positions = array_flip($ids);
        foreach ($items as $index => $item) {
            $items[$index]['borrow_images'] = [];
            $items[$index]['return_images'] = [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->db->prepare(
            "SELECT transaction_id, type, id, file_name, sort_order
             FROM transaction_images WHERE transaction_id IN ($placeholders)
             ORDER BY transaction_id, type, sort_order, id"
        );
        $statement->execute($ids);
        while ($image = $statement->fetch(PDO::FETCH_ASSOC)) {
            $index = $positions[$image['transaction_id']];
            $field = (int) $image['type'] === 1 ? 'borrow_images' : 'return_images';
            $items[$index][$field][] = [
                'id' => (int) $image['id'],
                'file_name' => $image['file_name'],
                'sort_order' => (int) $image['sort_order'],
            ];
        }
        return $items;
    }
}
