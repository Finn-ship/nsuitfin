<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\util\Collection;
use RuntimeException;
use Throwable;

final class SubscriptionService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Redeem a code once and atomically credit its tokens to the user's balance.
     *
     * @return int|null Token amount credited, or null when the code is unavailable.
     */
    public function redeemCode(int $userId, string $code): ?int
    {
        $code = strtoupper(trim($code));
        if ($userId < 1 || preg_match('/\A[A-F0-9]{32}\z/', $code) !== 1) {
            return null;
        }

        $this->db->beginTransaction();
        try {
            $tokenCode = $this->db->fetchRow(
                'SELECT id, nbr_jeton FROM code_jeton WHERE code = ? AND consomme = ?',
                [$code, 0]
            );
            if ($tokenCode === null) {
                $this->db->rollBack();
                return null;
            }

            $tokenData = $tokenCode->getData();
            $codeId = (int) ($tokenData['id'] ?? 0);
            $tokenCount = (int) ($tokenData['nbr_jeton'] ?? 0);
            if ($codeId < 1 || $tokenCount < 1) {
                $this->db->rollBack();
                return null;
            }

            $consume = $this->db->runQuery(
                'UPDATE code_jeton SET consomme = ? WHERE id = ? AND consomme = ?',
                [1, $codeId, 0]
            );
            if ($consume->rowCount() !== 1) {
                $this->db->rollBack();
                return null;
            }

            $balance = $this->db->runQuery(
                'UPDATE user_jeton SET jeton_disponible = jeton_disponible + ?, date_modification = CURRENT_TIMESTAMP WHERE user_id = ?',
                [$tokenCount, $userId]
            );
            if ($balance->rowCount() !== 1) {
                throw new RuntimeException('Le solde de jetons de cet utilisateur est introuvable.');
            }

            $this->db->runQuery(
                'INSERT INTO user_code (user_id, code_jeton_id, nbr_jeton_acquis) VALUES (?, ?, ?)',
                [$userId, $codeId, $tokenCount]
            );
            $this->db->commit();
            return $tokenCount;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function balanceForUser(int $userId): int
    {
        return max(0, (int) $this->db->fetchField(
            'SELECT jeton_disponible FROM user_jeton WHERE user_id = ?',
            [$userId]
        ));
    }

    /**
     * Atomically debit one token per analyzed exercise and record the use.
     *
     * @return bool False if the user has no balance row or insufficient tokens
     */
    public function consumeForAnalysis(int $userId, int $exerciseCount): bool
    {
        if ($userId < 1 || $exerciseCount < 2) {
            return false;
        }

        $this->db->beginTransaction();
        try {
            $balance = $this->db->runQuery(
                'UPDATE user_jeton SET jeton_disponible = jeton_disponible - ?, date_modification = CURRENT_TIMESTAMP '
                . 'WHERE user_id = ? AND jeton_disponible >= ?',
                [$exerciseCount, $userId, $exerciseCount]
            );
            if ($balance->rowCount() !== 1) {
                $this->db->rollBack();
                return false;
            }

            $this->db->runQuery(
                'INSERT INTO user_jeton_conso (user_id, nbr_exercice, nbr_jeton_consomme) VALUES (?, ?, ?)',
                [$userId, $exerciseCount, $exerciseCount]
            );
            $this->db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function codeHistoryForUser(int $userId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT code_jeton.code, user_code.nbr_jeton_acquis, user_code.date_utilisation '
            . 'FROM user_code INNER JOIN code_jeton ON code_jeton.id = user_code.code_jeton_id '
            . 'WHERE user_code.user_id = ? ORDER BY user_code.id DESC',
            [$userId]
        );
        $history = [];
        foreach ($rows as $row) {
            if ($row instanceof Collection) {
                $history[] = $row->getData();
            } elseif (is_array($row)) {
                $history[] = $row;
            }
        }
        return $history;
    }
}
