<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\AuthService;
use App\Service\PasswordHasher;
use flight\database\SimplePdo;
use flight\Session;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    public function testRegistrationCreatesUserTokenBalanceAtZero(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, organization_id INTEGER NOT NULL, full_name TEXT NOT NULL, email TEXT NOT NULL, password_hash TEXT NOT NULL, account_role TEXT NOT NULL, superuser INTEGER NOT NULL DEFAULT 0)');
        $db->exec('CREATE TABLE user_jeton (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL UNIQUE, jeton_disponible INTEGER NOT NULL DEFAULT 0)');
        $session = new Session(['start_session' => false, 'test_mode' => true, 'test_session_id' => 'auth-service-test']);
        $auth = new AuthService($db, $session, new PasswordHasher());

        $this->assertTrue($auth->register('Entreprise', 'Alice Exemple', 'alice@example.com', 'correct horse battery'));
        $this->assertSame(0, (int) $db->fetchField('SELECT jeton_disponible FROM user_jeton WHERE user_id = ?', [1]));
        $this->assertSame(1, (int) $db->fetchField('SELECT COUNT(*) FROM user_jeton'));
    }
}
