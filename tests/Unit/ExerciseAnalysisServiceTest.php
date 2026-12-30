<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\AnalysisCalculator;
use App\Service\ExerciseAnalysisChartBuilder;
use App\Service\ExerciseAnalysisService;
use flight\database\SimplePdo;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ExerciseAnalysisServiceTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var ExerciseAnalysisService */
    private $service;

    /** @var FakeAnalysisCalculator */
    private $calculator;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('CREATE TABLE exercises (id INTEGER PRIMARY KEY, entity_id INTEGER NOT NULL, code TEXT NOT NULL, start_date TEXT NOT NULL, end_date TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE analyse_option (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE exercice_analyse_option (id INTEGER PRIMARY KEY, exercice_id INTEGER NOT NULL, analyse_option_id INTEGER NOT NULL, requis INTEGER NOT NULL)');
        $this->db->exec('CREATE TABLE exercice_donnee (id INTEGER PRIMARY KEY, exercice_id INTEGER NOT NULL, rubrique_id INTEGER NOT NULL, montant NUMERIC NOT NULL)');
        $this->db->exec('CREATE TABLE financial_data_requirements (id INTEGER PRIMARY KEY, code TEXT NOT NULL)');
        $this->db->exec('INSERT INTO exercises VALUES (1, 10, "FY2024", "2024-01-01", "2024-12-31"), (2, 10, "FY2025", "2025-01-01", "2025-12-31"), (3, 11, "FY2025", "2025-01-01", "2025-12-31")');
        $this->db->exec('INSERT INTO analyse_option VALUES (1, "rentabilite"), (2, "liquidite")');
        $this->db->exec('INSERT INTO exercice_analyse_option VALUES (1, 1, 1, 1), (2, 1, 2, 1), (3, 2, 1, 1), (4, 2, 2, 0), (5, 3, 1, 1)');
        $this->db->exec('INSERT INTO financial_data_requirements VALUES (1, "R1")');
        $this->db->exec('INSERT INTO exercice_donnee VALUES (1, 1, 1, 100), (2, 2, 1, 120)');

        $this->calculator = new FakeAnalysisCalculator();
        $this->service = new ExerciseAnalysisService($this->db, $this->calculator, new ExerciseAnalysisChartBuilder());
    }

    public function testItCalculatesSharedAnalysesForTwoExercisesAndPassesTheirDataToTheCalculator(): void
    {
        $result = $this->service->analyze(10, [1, 2]);

        $this->assertSame(['rentabilite'], array_column($this->calculator->analyses, 'code'));
        $this->assertSame(['FY2024', 'FY2025'], array_column($result['exercises'], 'code'));
        $this->assertSame('120', $this->calculator->exercises[1]['data']['R1']);
    }

    public function testItRejectsAnExerciseOutsideTheCurrentEntity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('introuvable pour cette entité');

        $this->service->analyze(10, [1, 3]);
    }

    public function testItStopsWhenTheSelectedExercisesHaveNoAnalysisInCommon(): void
    {
        $this->db->exec('UPDATE exercice_analyse_option SET requis = 0 WHERE exercice_id = 2');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ne partagent aucune analyse');

        $this->service->analyze(10, [1, 2]);
    }

    public function testItRequiresAtLeastTwoExercises(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('au moins deux exercices');

        $this->service->analyze(10, [1]);
    }
}

final class FakeAnalysisCalculator implements AnalysisCalculator
{
    /** @var array<int,array{id:int,code:string,start_date:string,end_date:string,data:array<string,string>}> */
    public $exercises = [];

    /** @var array<int,array{id:int,code:string}> */
    public $analyses = [];

    /**
     * @param array<int,array{id:int,code:string,start_date:string,end_date:string,data:array<string,string>}> $exercises
     * @param array<int,array{id:int,code:string}> $analyses
     * @return array<int,array{id:int,code:string,label:string,metrics:array<int,array{key:string,label:string,unit:string,values:array<int,float|null>}>}>
     */
    public function calculate(array $exercises, array $analyses): array
    {
        $this->exercises = $exercises;
        $this->analyses = $analyses;
        return [];
    }
}
