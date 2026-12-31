<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Service\AuthService;
use flight\Engine;

final class SuperuserMiddleware
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    public function __construct(Engine $app, AuthService $auth)
    {
        $this->app = $app;
        $this->auth = $auth;
    }

    /** @param array<string,mixed> $params */
    public function before(array $params): void
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->redirect('login');
            return;
        }

        if ((int) ($user['superuser'] ?? 0) !== 1) {
            $this->app->halt(403, 'Accès réservé aux superusers.');
        }
    }
}
