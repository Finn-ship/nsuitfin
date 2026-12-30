<?php

declare(strict_types=1);

namespace App\Service;

use flight\database\SimplePdo;
use flight\Session;

final class AccountSettingsService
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

    public function updateProfile(int $userId, int $organizationId, string $fullName): bool
    {
        $exists = $this->db->fetchField(
            'SELECT id FROM users WHERE id = ? AND organization_id = ?',
            [$userId, $organizationId]
        );
        if ($exists === false) {
            return false;
        }

        $this->db->runQuery(
            'UPDATE users SET full_name = ? WHERE id = ? AND organization_id = ?',
            [$fullName, $userId, $organizationId]
        );
        $this->session->set('full_name', $fullName);
        return true;
    }

    public function changePassword(int $userId, int $organizationId, string $currentPassword, string $newPassword): bool
    {
        $user = $this->db->fetchRow(
            'SELECT password_hash FROM users WHERE id = ? AND organization_id = ?',
            [$userId, $organizationId]
        );
        if ($user === null) {
            return false;
        }
        $userData = $user->getData();
        if (!$this->passwordHasher->verify($currentPassword, (string) ($userData['password_hash'] ?? ''))) {
            return false;
        }

        $this->db->runQuery(
            'UPDATE users SET password_hash = ? WHERE id = ? AND organization_id = ?',
            [$this->passwordHasher->hash($newPassword), $userId, $organizationId]
        );
        $this->session->regenerate(true);
        return true;
    }
}
