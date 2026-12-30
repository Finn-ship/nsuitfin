<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\ExerciseService;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

final class ExerciseServiceTest extends TestCase
{
    /** @var SimplePdo */ private $db;
    /** @var ExerciseService */ private $service;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('CREATE TABLE exercises (id INTEGER PRIMARY KEY AUTOINCREMENT, entity_id INTEGER NOT NULL, code TEXT NOT NULL, start_date TEXT NOT NULL, end_date TEXT NOT NULL, archived INTEGER NOT NULL DEFAULT 0, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE (entity_id, code))');
        $this->db->exec('CREATE TABLE exercice_donnee (id INTEGER PRIMARY KEY AUTOINCREMENT, exercice_id INTEGER NOT NULL, rubrique_id INTEGER NOT NULL, montant NUMERIC NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE (exercice_id, rubrique_id))');
        $this->db->exec('CREATE TABLE analyse_option (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $this->db->exec('INSERT INTO analyse_option (id, libelle) VALUES (1, "rentabilite"), (2, "liquidite"), (3, "efficacite")');
        $this->db->exec('CREATE TABLE financial_data_requirements (id INTEGER PRIMARY KEY, code TEXT NOT NULL, libelle TEXT NOT NULL, libelle_moteur TEXT NOT NULL, type_etat TEXT NOT NULL)');
        $this->db->exec('INSERT INTO financial_data_requirements (id, code, libelle, libelle_moteur, type_etat) VALUES (1, "B1", "Total actif", "Total Assets", "bilan"), (2, "R2", "Cout ventes", "Cost of Goods Sold", "resultat")');
        $this->db->exec('CREATE TABLE analyse_financial_data (id INTEGER PRIMARY KEY, analyse_option_id INTEGER NOT NULL, financial_data_requirements_id INTEGER NOT NULL)');
        $this->db->exec('INSERT INTO analyse_financial_data (id, analyse_option_id, financial_data_requirements_id) VALUES (1, 1, 1), (2, 2, 2), (3, 3, 1), (4, 3, 2)');
        $this->db->exec('CREATE TABLE exercice_analyse_option (id INTEGER PRIMARY KEY AUTOINCREMENT, exercice_id INTEGER NOT NULL, analyse_option_id INTEGER NOT NULL, requis INTEGER NOT NULL DEFAULT 0, UNIQUE (exercice_id, analyse_option_id))');
        $this->service = new ExerciseService($this->db);
    }

    public function testRequiredFinancialDataIsFilteredAndDeduplicatedByAnalysisOptions(): void
    {
        $items = $this->service->listRequiredFinancialData([1, 2, 3, 0, -1, 1]);
        $this->assertSame(['B1', 'R2'], array_column($items, 'code'));
        $this->assertSame([], $this->service->listRequiredFinancialData([]));
    }

    public function testCreateAndUpdateSynchronizeRequiredAnalysisOptions(): void
    {
        $id = $this->service->create(8, $this->data('FY2025'), [1, 3]);
        $options = $this->service->listAnalysisOptions($id);
        $this->assertSame([1, 0, 1], array_column($options, 'requis'));
        $this->assertSame(['rentabilite', 'liquidite', 'efficacite'], array_column($options, 'libelle'));

        $this->assertTrue($this->service->update($id, 8, $this->data('FY2025'), [2]));
        $options = $this->service->listAnalysisOptions($id);
        $this->assertSame([0, 1, 0], array_column($options, 'requis'));
        $this->assertSame(3, (int) $this->db->fetchField('SELECT COUNT(*) FROM exercice_analyse_option WHERE exercice_id = ?', [$id]));
    }

    public function testExerciseCanBeCreatedListedAndUpdatedForItsEntity(): void
    {
        $id = $this->service->create(8, $this->data('FY2025'));
        $this->service->create(9, $this->data('FY2025'));

        $this->assertSame(1, count($this->service->listForEntity(8)));
        $this->assertTrue($this->service->codeExists(8, 'FY2025'));
        $this->assertTrue($this->service->codeExists(9, 'FY2025', $id));
        $this->assertTrue($this->service->update($id, 8, ['code' => 'FY2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'archived' => 1]));
        $this->assertNull($this->service->find($id, 9));
        $exercise = $this->service->find($id, 8);
        $this->assertNotNull($exercise);
        $this->assertSame('FY2026', $exercise['code']);
        $this->assertSame(1, (int) $exercise['archived']);
    }

    public function testExerciseCodeIsUniqueWithinAnEntityButReusableByAnotherEntity(): void
    {
        $this->service->create(8, $this->data('FY2025'));
        $this->assertTrue($this->service->codeExists(8, 'FY2025'));
        $this->assertFalse($this->service->codeExists(8, 'FY2025', 1));
        $this->assertFalse($this->service->codeExists(9, 'FY2025'));
        $this->service->create(9, $this->data('FY2025'));
        $this->expectException(\PDOException::class);
        $this->service->create(8, $this->data('FY2025'));
    }

    public function testExerciseDataIsListedScopedAndUpdatedTogether(): void
    {
        $exerciseId = $this->service->create(8, $this->data('FY2025'));
        $otherExerciseId = $this->service->create(9, $this->data('FY2025'));
        $this->db->exec('INSERT INTO exercice_donnee (exercice_id, rubrique_id, montant) VALUES (' . $exerciseId . ', 1, 125.5), (' . $exerciseId . ', 2, 20), (' . $otherExerciseId . ', 1, 900)');

        $rows = $this->service->listExerciseData($exerciseId, 8);
        $this->assertCount(2, $rows);
        $this->assertSame(['B1', 'R2'], array_column($rows, 'code'));
        $this->assertSame([], $this->service->listExerciseData($exerciseId, 9));

        $this->service->updateExerciseData($exerciseId, 8, [$rows[0]['id'] => '250,75', $rows[1]['id'] => '-32.5']);
        $this->assertSame(250.75, (float) $this->db->fetchField('SELECT montant FROM exercice_donnee WHERE id = ?', [$rows[0]['id']]));
        $this->assertSame(-32.5, (float) $this->db->fetchField('SELECT montant FROM exercice_donnee WHERE id = ?', [$rows[1]['id']]));
        $this->assertSame(900.0, (float) $this->db->fetchField('SELECT montant FROM exercice_donnee WHERE exercice_id = ?', [$otherExerciseId]));
    }

    public function testExerciseDataUpdateRejectsInvalidOrIncompleteAmountsWithoutWriting(): void
    {
        $exerciseId = $this->service->create(8, $this->data('FY2025'));
        $this->db->exec('INSERT INTO exercice_donnee (exercice_id, rubrique_id, montant) VALUES (' . $exerciseId . ', 1, 125.5), (' . $exerciseId . ', 2, 20)');
        $rows = $this->service->listExerciseData($exerciseId, 8);

        foreach ([[$rows[0]['id'] => '999', $rows[1]['id'] => 'invalid'], [$rows[0]['id'] => '999']] as $amounts) {
            try {
                $this->service->updateExerciseData($exerciseId, 8, $amounts);
                $this->fail('Expected invalid amounts to be rejected.');
            } catch (\InvalidArgumentException $exception) {
                $this->assertSame(125.5, (float) $this->db->fetchField('SELECT montant FROM exercice_donnee WHERE id = ?', [$rows[0]['id']]));
            }
        }
    }

    /** @return array{code:string,start_date:string,end_date:string,archived:int} */
    private function data(string $code): array
    {
        return ['code' => $code, 'start_date' => '2025-01-01', 'end_date' => '2025-12-31', 'archived' => 0];
    }
}
