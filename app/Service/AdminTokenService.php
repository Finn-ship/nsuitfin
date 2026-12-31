<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\util\Collection;
use Throwable;

final class AdminTokenService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array<int,string> Generated codes
     */
    public function generateCodes(int $tokenCount): array
    {
        if ($tokenCount < 1 || $tokenCount > 1000000) {
            throw new \InvalidArgumentException('Le nombre de jetons doit être compris entre 1 et 1 000 000.');
        }

        $codes = [];
        $this->db->beginTransaction();
        try {
            while (count($codes) < 10) {
                $code = strtoupper(bin2hex(random_bytes(16)));
                if ($this->db->fetchRow('SELECT id FROM code_jeton WHERE code = ?', [$code]) !== null) {
                    continue;
                }

                $this->db->runQuery(
                    'INSERT INTO code_jeton (code, nbr_jeton, consomme) VALUES (?, ?, ?)',
                    [$code, $tokenCount, 0]
                );
                $codes[] = $code;
            }
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return $codes;
    }

    /** @return array<int,array<string,mixed>> */
    public function availableCodes(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, code, nbr_jeton, date_creation FROM code_jeton WHERE consomme = ? ORDER BY id DESC',
            [0]
        );
        $codes = [];
        foreach ($rows as $row) {
            if ($row instanceof Collection) {
                $codes[] = $row->getData();
            } elseif (is_array($row)) {
                $codes[] = $row;
            }
        }
        return $codes;
    }
}
