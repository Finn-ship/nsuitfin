<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\Session;
use PDOException;
use Throwable;

class AuthService
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var PasswordHasher */
    private $passwordHasher;

    public function __construct(SimplePdo $db, Session $session, PasswordHasher $passwordHasher)
    {
        $this->db = $db;
        $this->session = $session;
        $this->passwordHasher = $passwordHasher;
    }

    /**
     * Create an organization and its first owner account in one transaction.
     *
     * @return bool False when the normalized email is already registered.
     */
    public function register(string $organizationName, string $fullName, string $email, string $password): bool
    {
        if ($this->emailExists($email)) {
            return false;
        }

        $this->db->beginTransaction();
        try {
            $this->db->runQuery(
                'INSERT INTO organizations (name) VALUES (?)',
                [$organizationName]
            );
            $organizationId = (int) $this->db->lastInsertId();

            $this->db->runQuery(
                'INSERT INTO users (organization_id, full_name, email, password_hash, account_role, superuser) VALUES (?, ?, ?, ?, ?, ?)',
                [$organizationId, $fullName, $email, $this->passwordHasher->hash($password), 'owner', 0]
            );
            $userId = (int) $this->db->lastInsertId();
            $this->db->runQuery(
                'INSERT INTO user_jeton (user_id, jeton_disponible) VALUES (?, ?)',
                [$userId, 0]
            );
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            // The unique index is the final guard if two registrations race.
            if ($exception instanceof PDOException) {
                if ($this->emailExists($email)) {
                    return false;
                }
            }

            throw $exception;
        }

        $this->startAuthenticatedSession($userId, $organizationId, $fullName);
        return true;
    }

    public function login(string $email, string $password): bool
    {
        $user = $this->db->fetchRow(
            'SELECT id, organization_id, full_name, password_hash FROM users WHERE email = ?',
            [$email]
        );

        if ($user === null) {
            return false;
        }
        $userData = $user->getData();
        if (!$this->passwordHasher->verify($password, (string) ($userData['password_hash'] ?? ''))) {
            return false;
        }

        $userId = (int) ($userData['id'] ?? 0);
        $organizationId = (int) ($userData['organization_id'] ?? 0);
        $fullName = (string) ($userData['full_name'] ?? '');

        if ($this->passwordHasher->needsRehash((string) ($userData['password_hash'] ?? ''))) {
            $this->db->runQuery(
                'UPDATE users SET password_hash = ? WHERE id = ?',
                [$this->passwordHasher->hash($password), $userId]
            );
        }

        $this->startAuthenticatedSession($userId, $organizationId, $fullName);
        return true;
    }

    /** @return array<string,mixed>|null */
    public function currentUser(): ?array
    {
        $userId = filter_var($this->session->get('user_id'), FILTER_VALIDATE_INT);
        $organizationId = filter_var($this->session->get('organization_id'), FILTER_VALIDATE_INT);
        if (!$userId || !$organizationId) {
            return null;
        }

        $user = $this->db->fetchRow(
            'SELECT users.id, users.organization_id, users.full_name, users.email, users.account_role AS role, users.superuser, organizations.name AS organization_name '
            . 'FROM users INNER JOIN organizations ON organizations.id = users.organization_id '
            . 'WHERE users.id = ? AND users.organization_id = ?',
            [(int) $userId, (int) $organizationId]
        );

        if ($user === null) {
            $this->session->delete('user_id')->delete('organization_id')->delete('full_name');
            return null;
        }

        return $user->getData();
    }

    public function logout(): void
    {
        $this->session->clear()->regenerate(true);
    }

    /** @phpstan-impure */
    private function emailExists(string $email): bool
    {
        return $this->db->fetchRow('SELECT id FROM users WHERE email = ?', [$email]) !== null;
    }

    private function startAuthenticatedSession(int $userId, int $organizationId, string $fullName): void
    {
        $this->session->regenerate(true);
        $this->session->set('user_id', $userId);
        $this->session->set('organization_id', $organizationId);
        $this->session->set('full_name', $fullName);
    }

}
