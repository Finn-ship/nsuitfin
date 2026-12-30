<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\util\Collection;

final class EntityService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** @param array<string,string|null> $data */
    public function create(int $userId, int $organizationId, array $data): int
    {
        $this->db->runQuery(
            'INSERT INTO entities (user_id, organization_id, name, sector, legal_form, address, country, nif, stat, rcs, currency) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $organizationId,
                $data['name'],
                $data['sector'],
                $data['legal_form'],
                $data['address'],
                $data['country'],
                $data['nif'],
                $data['stat'],
                $data['rcs'],
                $data['currency'],
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    /** @param array<string,string|null> $data */
    public function update(int $entityId, int $userId, int $organizationId, array $data): bool
    {
        $statement = $this->db->runQuery(
            'UPDATE entities SET name = ?, sector = ?, legal_form = ?, address = ?, country = ?, '
            . 'nif = ?, stat = ?, rcs = ?, currency = ?, updated_at = CURRENT_TIMESTAMP '
            . 'WHERE id = ? AND user_id = ? AND organization_id = ?',
            [
                $data['name'],
                $data['sector'],
                $data['legal_form'],
                $data['address'],
                $data['country'],
                $data['nif'],
                $data['stat'],
                $data['rcs'],
                $data['currency'],
                $entityId,
                $userId,
                $organizationId,
            ]
        );

        return $statement->rowCount() > 0 || $this->findForUser($entityId, $userId, $organizationId) !== null;
    }

    /** @return array<string,mixed>|null */
    public function findForUser(int $entityId, int $userId, int $organizationId): ?array
    {
        $entity = $this->db->fetchRow(
            'SELECT id, name, sector, legal_form, address, country, nif, stat, rcs, currency '
            . 'FROM entities WHERE id = ? AND user_id = ? AND organization_id = ?',
            [$entityId, $userId, $organizationId]
        );

        return $entity === null ? null : $entity->getData();
    }

    /** @return array<int,array<string,mixed>> */
    public function listForUser(int $userId, int $organizationId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, name, sector, legal_form, country, currency FROM entities '
            . 'WHERE user_id = ? AND organization_id = ? ORDER BY name ASC, id ASC',
            [$userId, $organizationId]
        );

        $entities = [];
        foreach ($rows as $row) {
            if ($row instanceof Collection) {
                $entities[] = $row->getData();
            } elseif (is_array($row)) {
                $entities[] = $row;
            }
        }
        return $entities;
    }
}
