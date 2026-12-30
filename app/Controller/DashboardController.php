<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AuthService;
use flight\Engine;

final class DashboardController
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

    public function index(): void
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->redirect('login');
            return;
        }

        $this->app->render('dashboard/index', [
            'user' => $user,
        ]);
    }
}
