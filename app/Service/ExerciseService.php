<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\util\Collection;

final class ExerciseService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** @param array{code:string,start_date:string,end_date:string,archived:int} $data */
    public function create(int $entityId, array $data): int
    {
        $this->db->runQuery(
            'INSERT INTO exercises (entity_id, code, start_date, end_date, archived) VALUES (?, ?, ?, ?, ?)',
            [$entityId, $data['code'], $data['start_date'], $data['end_date'], $data['archived']]
        );
        return (int) $this->db->lastInsertId();
    }

    /** @param array{code:string,start_date:string,end_date:string,archived:int} $data */
    public function update(int $id, int $entityId, array $data): bool
    {
        $statement = $this->db->runQuery(
            'UPDATE exercises SET code = ?, start_date = ?, end_date = ?, archived = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND entity_id = ?',
            [$data['code'], $data['start_date'], $data['end_date'], $data['archived'], $id, $entityId]
        );
        return $statement->rowCount() > 0 || $this->find($id, $entityId) !== null;
    }

    /** @return array<string,mixed>|null */
    public function find(int $id, int $entityId): ?array
    {
        $row = $this->db->fetchRow('SELECT id, entity_id, code, start_date, end_date, archived FROM exercises WHERE id = ? AND entity_id = ?', [$id, $entityId]);
        return $row === null ? null : $row->getData();
    }

    /** @return array<int,array<string,mixed>> */
    public function listForEntity(int $entityId): array
    {
        $rows = $this->db->fetchAll('SELECT id, code, start_date, end_date, archived FROM exercises WHERE entity_id = ? ORDER BY start_date DESC, id DESC', [$entityId]);
        $result = [];
        foreach ($rows as $row) {
            if ($row instanceof Collection) {
                $result[] = $row->getData();
            } elseif (is_array($row)) {
                $result[] = $row;
            }
        }
        return $result;
    }

    public function codeExists(int $entityId, string $code, ?int $exceptId = null): bool
    {
        $sql = 'SELECT id FROM exercises WHERE entity_id = ? AND code = ?';
        $params = [$entityId, $code];
        if ($exceptId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $exceptId;
        }
        return $this->db->fetchRow($sql, $params) !== null;
    }
}
