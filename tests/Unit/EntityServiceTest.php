<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\EntityService;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

final class EntityServiceTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var EntityService */
    private $service;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('CREATE TABLE entities (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            organization_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            sector TEXT NOT NULL,
            legal_form TEXT NOT NULL,
            address TEXT NOT NULL,
            country TEXT NOT NULL,
            nif TEXT NULL,
            stat TEXT NULL,
            rcs TEXT NULL,
            currency TEXT NOT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
        )');
        $this->service = new EntityService($this->db);
    }

    public function testEntityCanBeCreatedAndListedOnlyForItsOwnerAndOrganization(): void
    {
        $id = $this->service->create(11, 4, $this->entityData('Entité A'));
        $this->service->create(12, 4, $this->entityData('Entité B'));
        $this->service->create(11, 5, $this->entityData('Autre organisation'));

        $entities = $this->service->listForUser(11, 4);

        $this->assertCount(1, $entities);
        $this->assertSame('Entité A', $entities[0]['name']);
        $this->assertSame('MGA', $entities[0]['currency']);
        $this->assertNotNull($this->service->findForUser($id, 11, 4));
        $this->assertNull($this->service->findForUser($id, 12, 4));
        $this->assertNull($this->service->findForUser($id, 11, 5));
    }

    public function testOnlyTheOwningUserInTheSameOrganizationCanUpdateAnEntity(): void
    {
        $id = $this->service->create(11, 4, $this->entityData('Avant'));

        $this->assertFalse($this->service->update($id, 12, 4, $this->entityData('Intrus')));
        $this->assertFalse($this->service->update($id, 11, 5, $this->entityData('Autre organisation')));
        $this->assertTrue($this->service->update($id, 11, 4, $this->entityData('Après')));

        $entity = $this->service->findForUser($id, 11, 4);
        $this->assertNotNull($entity);
        $this->assertSame('Après', $entity['name']);
    }

    /** @return array<string,string|null> */
    private function entityData(string $name): array
    {
        return [
            'name' => $name,
            'sector' => 'Conseil',
            'legal_form' => 'SARL',
            'address' => 'Antananarivo',
            'country' => 'MG',
            'nif' => null,
            'stat' => null,
            'rcs' => null,
            'currency' => 'MGA',
        ];
    }
}
