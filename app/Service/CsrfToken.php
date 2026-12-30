<?php

declare(strict_types=1);

namespace App\Service;

use flight\Session;

final class CsrfToken
{
    private const SESSION_KEY = 'csrf_token';

    /** @var Session */
    private $session;

    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    public function getToken(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (is_string($token) && strlen($token) === 64) {
            return $token;
        }

        $token = bin2hex(random_bytes(32));
        $this->session->set(self::SESSION_KEY, $token);
        return $token;
    }

    public function isValid(string $submittedToken): bool
    {
        $storedToken = $this->session->get(self::SESSION_KEY);
        return is_string($storedToken)
            && $storedToken !== ''
            && $submittedToken !== ''
            && hash_equals($storedToken, $submittedToken);
    }
}
