<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\util\Collection;
use InvalidArgumentException;
use Throwable;

final class ExerciseService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @param array{code:string,start_date:string,end_date:string,archived:int} $data
     * @param array<int,int> $requiredOptionIds
     */
    public function create(int $entityId, array $data, array $requiredOptionIds = []): int
    {
        $this->db->beginTransaction();
        try {
            $this->db->runQuery(
                'INSERT INTO exercises (entity_id, code, start_date, end_date, archived) VALUES (?, ?, ?, ?, ?)',
                [$entityId, $data['code'], $data['start_date'], $data['end_date'], $data['archived']]
            );
            $id = (int) $this->db->lastInsertId();
            $this->syncAnalysisOptions($id, $requiredOptionIds);
            $this->db->commit();
            return $id;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    /**
     * @param array{code:string,start_date:string,end_date:string,archived:int} $data
     * @param array<int,int> $requiredOptionIds
     */
    public function update(int $id, int $entityId, array $data, array $requiredOptionIds = []): bool
    {
        $this->db->beginTransaction();
        try {
            $statement = $this->db->runQuery(
                'UPDATE exercises SET code = ?, start_date = ?, end_date = ?, archived = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND entity_id = ?',
                [$data['code'], $data['start_date'], $data['end_date'], $data['archived'], $id, $entityId]
            );
            if ($statement->rowCount() === 0 && $this->find($id, $entityId) === null) {
                $this->db->rollBack();
                return false;
            }
            $this->syncAnalysisOptions($id, $requiredOptionIds);
            $this->db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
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

    /** @return array<int,array{id:int,rubrique_id:int,code:string,libelle:string,montant:string}> */
    public function listExerciseData(int $exerciseId, int $entityId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ed.id, ed.rubrique_id, fdr.code, fdr.libelle, ed.montant '
            . 'FROM exercice_donnee ed '
            . 'INNER JOIN exercises e ON e.id = ed.exercice_id '
            . 'INNER JOIN financial_data_requirements fdr ON fdr.id = ed.rubrique_id '
            . 'WHERE ed.exercice_id = ? AND e.entity_id = ? ORDER BY fdr.type_etat, fdr.code',
            [$exerciseId, $entityId]
        );
        $result = [];
        foreach ($rows as $row) {
            $data = $row instanceof Collection ? $row->getData() : (is_array($row) ? $row : []);
            if ($data !== []) {
                $result[] = [
                    'id' => (int) $data['id'],
                    'rubrique_id' => (int) $data['rubrique_id'],
                    'code' => (string) $data['code'],
                    'libelle' => (string) $data['libelle'],
                    'montant' => (string) $data['montant'],
                ];
            }
        }
        return $result;
    }

    /** @param array<int,string> $amounts */
    public function updateExerciseData(int $exerciseId, int $entityId, array $amounts): void
    {
        $items = $this->listExerciseData($exerciseId, $entityId);
        $expectedIds = [];
        foreach ($items as $item) $expectedIds[$item['id']] = true;
        if (count($amounts) !== count($expectedIds) || array_diff_key($expectedIds, $amounts) !== [] || array_diff_key($amounts, $expectedIds) !== []) {
            throw new InvalidArgumentException('La liste des montants a changé. Rechargez la page puis réessayez.');
        }

        $normalized = [];
        foreach ($amounts as $id => $rawAmount) {
            $amount = str_replace(',', '.', trim($rawAmount));
            if (preg_match('/^-?\d{1,16}(?:\.\d{1,4})?$/', $amount) !== 1) {
                throw new InvalidArgumentException('Chaque montant doit être un nombre avec quatre décimales maximum.');
            }
            $normalized[(int) $id] = $amount;
        }

        $this->db->beginTransaction();
        try {
            foreach ($normalized as $id => $amount) {
                $this->db->runQuery(
                    'UPDATE exercice_donnee SET montant = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND exercice_id = ?',
                    [$amount, $id, $exerciseId]
                );
            }
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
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

    /** @return array<int,array{id:int,libelle:string,requis:int}> */
    public function listAnalysisOptions(?int $exerciseId = null): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ao.id, ao.libelle, COALESCE(eao.requis, 0) AS requis '
            . 'FROM analyse_option ao LEFT JOIN exercice_analyse_option eao '
            . 'ON eao.analyse_option_id = ao.id AND eao.exercice_id = ? ORDER BY ao.id ASC',
            [$exerciseId]
        );
        $result = [];
        foreach ($rows as $row) {
            $data = $row instanceof Collection ? $row->getData() : (is_array($row) ? $row : []);
            if ($data !== []) {
                $result[] = ['id' => (int) $data['id'], 'libelle' => (string) $data['libelle'], 'requis' => (int) $data['requis']];
            }
        }
        return $result;
    }

    /**
     * @param array<int,int> $optionIds
     * @return array<int,array{id:int,code:string,libelle:string,libelle_moteur:string,type_etat:string}>
     */
    public function listRequiredFinancialData(array $optionIds): array
    {
        $optionIds = array_values(array_unique(array_filter($optionIds, static function (int $id): bool {
            return $id > 0;
        })));
        if ($optionIds === []) return [];

        $placeholders = implode(', ', array_fill(0, count($optionIds), '?'));
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT fdr.id, fdr.code, fdr.libelle, fdr.libelle_moteur, fdr.type_etat '
            . 'FROM analyse_financial_data afd '
            . 'INNER JOIN financial_data_requirements fdr ON fdr.id = afd.financial_data_requirements_id '
            . 'WHERE afd.analyse_option_id IN (' . $placeholders . ') ORDER BY fdr.type_etat ASC, fdr.code ASC',
            $optionIds
        );
        $result = [];
        foreach ($rows as $row) {
            $data = $row instanceof Collection ? $row->getData() : (is_array($row) ? $row : []);
            if ($data !== []) {
                $result[] = [
                    'id' => (int) $data['id'],
                    'code' => (string) $data['code'],
                    'libelle' => (string) $data['libelle'],
                    'libelle_moteur' => (string) $data['libelle_moteur'],
                    'type_etat' => (string) $data['type_etat'],
                ];
            }
        }
        return $result;
    }

    /** @param array<int,int> $requiredOptionIds */
    private function syncAnalysisOptions(int $exerciseId, array $requiredOptionIds): void
    {
        $required = array_fill_keys($requiredOptionIds, true);
        $this->db->runQuery('DELETE FROM exercice_analyse_option WHERE exercice_id = ?', [$exerciseId]);
        $options = $this->db->fetchAll('SELECT id FROM analyse_option ORDER BY id ASC');
        foreach ($options as $option) {
            $data = $option instanceof Collection ? $option->getData() : (is_array($option) ? $option : []);
            if (!isset($data['id'])) continue;
            $optionId = (int) $data['id'];
            $this->db->runQuery(
                'INSERT INTO exercice_analyse_option (exercice_id, analyse_option_id, requis) VALUES (?, ?, ?)',
                [$exerciseId, $optionId, isset($required[$optionId]) ? 1 : 0]
            );
        }
    }
}
