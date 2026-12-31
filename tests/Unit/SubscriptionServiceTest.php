<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\SubscriptionService;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

final class SubscriptionServiceTest extends TestCase
{
    public function testRedeemsCodeOnceAndCreditsBalanceAndHistoryAtomically(): void
    {
        $db = $this->database();
        $code = '0123456789ABCDEF0123456789ABCDEF';
        $db->runQuery('INSERT INTO code_jeton (code, nbr_jeton, consomme) VALUES (?, ?, ?)', [$code, 15, 0]);
        $db->runQuery('INSERT INTO user_jeton (user_id, jeton_disponible) VALUES (?, ?)', [8, 4]);
        $service = new SubscriptionService($db);

        $this->assertSame(15, $service->redeemCode(8, strtolower($code)));
        $this->assertSame(19, $service->balanceForUser(8));
        $this->assertCount(1, $service->codeHistoryForUser(8));
        $this->assertNull($service->redeemCode(8, $code));
        $this->assertSame(19, $service->balanceForUser(8));
        $this->assertSame(1, (int) $db->fetchField('SELECT COUNT(*) FROM user_code'));
    }

    public function testMissingBalanceRollsBackCodeConsumption(): void
    {
        $db = $this->database();
        $code = 'FEDCBA9876543210FEDCBA9876543210';
        $db->runQuery('INSERT INTO code_jeton (code, nbr_jeton, consomme) VALUES (?, ?, ?)', [$code, 5, 0]);
        $service = new SubscriptionService($db);

        try {
            $service->redeemCode(99, $code);
            $this->fail('Expected redeeming without a balance row to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Le solde de jetons de cet utilisateur est introuvable.', $exception->getMessage());
        }

        $this->assertSame(0, (int) $db->fetchField('SELECT consomme FROM code_jeton WHERE code = ?', [$code]));
        $this->assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM user_code'));
    }

    public function testRejectsMalformedCodeWithoutDatabaseChanges(): void
    {
        $db = $this->database();
        $service = new SubscriptionService($db);

        $this->assertNull($service->redeemCode(1, 'not-a-token'));
        $this->assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM code_jeton'));
    }

    public function testAnalysisConsumptionDebitsOneTokenPerExerciseAndRecordsUsage(): void
    {
        $db = $this->database();
        $db->runQuery('INSERT INTO user_jeton (user_id, jeton_disponible) VALUES (?, ?)', [12, 6]);
        $service = new SubscriptionService($db);

        $this->assertTrue($service->consumeForAnalysis(12, 4));
        $this->assertSame(2, $service->balanceForUser(12));
        $this->assertSame(4, (int) $db->fetchField('SELECT nbr_exercice FROM user_jeton_conso WHERE user_id = ?', [12]));
        $this->assertSame(4, (int) $db->fetchField('SELECT nbr_jeton_consomme FROM user_jeton_conso WHERE user_id = ?', [12]));
    }

    public function testInsufficientBalanceDoesNotCreateConsumption(): void
    {
        $db = $this->database();
        $db->runQuery('INSERT INTO user_jeton (user_id, jeton_disponible) VALUES (?, ?)', [12, 2]);
        $service = new SubscriptionService($db);

        $this->assertFalse($service->consumeForAnalysis(12, 3));
        $this->assertSame(2, $service->balanceForUser(12));
        $this->assertSame(0, (int) $db->fetchField('SELECT COUNT(*) FROM user_jeton_conso'));
    }

    private function database(): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec('CREATE TABLE code_jeton (id INTEGER PRIMARY KEY AUTOINCREMENT, code VARCHAR(50) NOT NULL UNIQUE, nbr_jeton INTEGER NOT NULL, consomme INTEGER NOT NULL DEFAULT 0, date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE user_jeton (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL UNIQUE, jeton_disponible INTEGER NOT NULL DEFAULT 0, date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE user_code (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, code_jeton_id INTEGER NOT NULL UNIQUE, nbr_jeton_acquis INTEGER NOT NULL, date_utilisation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $db->exec('CREATE TABLE user_jeton_conso (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, nbr_exercice INTEGER NOT NULL, nbr_jeton_consomme INTEGER NOT NULL, date_conso TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        return $db;
    }
}
