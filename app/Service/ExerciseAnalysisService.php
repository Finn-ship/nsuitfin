<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\util\Collection;
use InvalidArgumentException;

final class ExerciseAnalysisService
{
    /** @var SimplePdo */
    private $db;

    /** @var AnalysisCalculator */
    private $calculator;

    /** @var ExerciseAnalysisChartBuilder */
    private $charts;

    public function __construct(SimplePdo $db, AnalysisCalculator $calculator, ExerciseAnalysisChartBuilder $charts)
    {
        $this->db = $db;
        $this->calculator = $calculator;
        $this->charts = $charts;
    }

    /**
     * @param array<int,int> $exerciseIds
     * @return array{exercises:array<int,array{id:int,code:string,start_date:string,end_date:string}>,analyses:array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>,chart:array<string,mixed>}>}>}
     */
    public function analyze(int $entityId, array $exerciseIds): array
    {
        $exerciseIds = array_values(array_unique($exerciseIds));
        if (count($exerciseIds) < 2) {
            throw new InvalidArgumentException('Sélectionnez au moins deux exercices pour lancer une analyse.');
        }

        foreach ($exerciseIds as $exerciseId) {
            if ($exerciseId < 1) {
                throw new InvalidArgumentException('La sélection d’exercices est invalide.');
            }
        }

        $placeholders = implode(', ', array_fill(0, count($exerciseIds), '?'));
        $exerciseRows = $this->db->fetchAll(
            'SELECT id, code, start_date, end_date FROM exercises WHERE entity_id = ? AND id IN (' . $placeholders . ') ORDER BY start_date ASC, id ASC',
            array_merge([$entityId], $exerciseIds)
        );
        $exerciseData = [];
        foreach ($exerciseRows as $row) {
            $data = $row instanceof Collection ? $row->getData() : (is_array($row) ? $row : []);
            if (isset($data['id'])) {
                $id = (int) $data['id'];
                $exerciseData[$id] = [
                    'id' => $id,
                    'code' => (string) $data['code'],
                    'start_date' => (string) $data['start_date'],
                    'end_date' => (string) $data['end_date'],
                    'data' => [],
                ];
            }
        }

        if (count($exerciseData) !== count($exerciseIds)) {
            throw new InvalidArgumentException('Un exercice sélectionné est introuvable pour cette entité.');
        }

        $analysisRows = $this->db->fetchAll(
            'SELECT ao.id, ao.libelle FROM analyse_option ao '
            . 'INNER JOIN exercice_analyse_option eao ON eao.analyse_option_id = ao.id '
            . 'WHERE eao.requis = 1 AND eao.exercice_id IN (' . $placeholders . ') '
            . 'GROUP BY ao.id, ao.libelle HAVING COUNT(DISTINCT eao.exercice_id) = ' . count($exerciseIds) . ' ORDER BY ao.id ASC',
            $exerciseIds
        );
        $analyses = [];
        foreach ($analysisRows as $row) {
            $data = $row instanceof Collection ? $row->getData() : (is_array($row) ? $row : []);
            if (isset($data['id'], $data['libelle'])) {
                $analyses[] = ['id' => (int) $data['id'], 'code' => (string) $data['libelle']];
            }
        }

        if ($analyses === []) {
            throw new InvalidArgumentException('Les exercices sélectionnés ne partagent aucune analyse.');
        }

        $dataRows = $this->db->fetchAll(
            'SELECT ed.exercice_id, fdr.code AS rubric_code, ed.montant '
            . 'FROM exercice_donnee ed '
            . 'INNER JOIN exercises e ON e.id = ed.exercice_id '
            . 'INNER JOIN financial_data_requirements fdr ON fdr.id = ed.rubrique_id '
            . 'WHERE e.entity_id = ? AND ed.exercice_id IN (' . $placeholders . ')',
            array_merge([$entityId], $exerciseIds)
        );
        foreach ($dataRows as $row) {
            $data = $row instanceof Collection ? $row->getData() : (is_array($row) ? $row : []);
            if (isset($data['exercice_id'], $data['rubric_code'], $data['montant'])) {
                $exerciseId = (int) $data['exercice_id'];
                if (isset($exerciseData[$exerciseId])) {
                    $exerciseData[$exerciseId]['data'][(string) $data['rubric_code']] = (string) $data['montant'];
                }
            }
        }

        $inputExercises = array_values($exerciseData);
        $metrics = $this->calculator->calculate($inputExercises, $analyses);
        $summary = [];
        foreach ($inputExercises as $exercise) {
            $summary[] = [
                'id' => $exercise['id'],
                'code' => $exercise['code'],
                'start_date' => $exercise['start_date'],
                'end_date' => $exercise['end_date'],
            ];
        }

        $metrics = $this->charts->build($metrics, $summary);

        return ['exercises' => $summary, 'analyses' => $metrics];
    }
}
