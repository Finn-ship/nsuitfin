<?php

declare(strict_types=1);

namespace App\Service;

final class PasswordHasher
{
    public function hash(string $password): string
    {
        return password_hash($password, $this->algorithm());
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm());
    }

    public function maxInputBytes(): int
    {
        return $this->algorithm() === PASSWORD_DEFAULT ? 72 : 1024;
    }

    private function algorithm(): string
    {
        return in_array('argon2id', password_algos(), true) ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }
}
