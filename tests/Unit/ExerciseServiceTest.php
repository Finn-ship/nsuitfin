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
        $this->service = new ExerciseService($this->db);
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

    /** @return array{code:string,start_date:string,end_date:string,archived:int} */
    private function data(string $code): array
    {
        return ['code' => $code, 'start_date' => '2025-01-01', 'end_date' => '2025-12-31', 'archived' => 0];
    }
}
