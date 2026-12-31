<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\AdminTokenService;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

final class AdminTokenServiceTest extends TestCase
{
    public function testGeneratesTenUniqueCodesAndListsOnlyAvailableCodes(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec('CREATE TABLE code_jeton (id INTEGER PRIMARY KEY AUTOINCREMENT, code VARCHAR(50) NOT NULL UNIQUE, nbr_jeton INTEGER NOT NULL, consomme INTEGER NOT NULL DEFAULT 0, date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $service = new AdminTokenService($db);

        $codes = $service->generateCodes(25);
        $this->assertCount(10, $codes);
        $this->assertCount(10, array_unique($codes));
        $this->assertSame(10, (int) $db->fetchField('SELECT COUNT(*) FROM code_jeton WHERE nbr_jeton = ?', [25]));

        $db->runQuery('UPDATE code_jeton SET consomme = ? WHERE code = ?', [1, $codes[0]]);
        $available = $service->availableCodes();
        $this->assertCount(9, $available);
        foreach ($available as $row) {
            $this->assertSame(25, (int) $row['nbr_jeton']);
            $this->assertNotSame($codes[0], $row['code']);
        }
    }

    public function testRejectsInvalidTokenAmount(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec('CREATE TABLE code_jeton (id INTEGER PRIMARY KEY AUTOINCREMENT, code VARCHAR(50) NOT NULL UNIQUE, nbr_jeton INTEGER NOT NULL, consomme INTEGER NOT NULL DEFAULT 0, date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $service = new AdminTokenService($db);

        $this->expectException(\InvalidArgumentException::class);
        $service->generateCodes(0);
    }
}
