<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\SuperuserMiddleware;
use App\Service\AuthService;
use flight\Engine;
use PHPUnit\Framework\TestCase;

final class SuperuserMiddlewareTest extends TestCase
{
    public function testRegularAuthenticatedUserIsDenied(): void
    {
        $auth = $this->createMock(AuthService::class);
        $auth->method('currentUser')->willReturn(['superuser' => 0]);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['halt', 'redirect'])
            ->getMock();
        $app->expects($this->once())->method('halt')->with(403, 'Accès réservé aux superusers.');
        $app->expects($this->never())->method('redirect');

        (new SuperuserMiddleware($app, $auth))->before([]);
    }

    public function testSuperuserCanContinueToAdminRoute(): void
    {
        $auth = $this->createMock(AuthService::class);
        $auth->method('currentUser')->willReturn(['superuser' => 1]);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['halt', 'redirect'])
            ->getMock();
        $app->expects($this->never())->method('halt');
        $app->expects($this->never())->method('redirect');

        (new SuperuserMiddleware($app, $auth))->before([]);
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $auth = $this->createMock(AuthService::class);
        $auth->method('currentUser')->willReturn(null);
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['halt', 'redirect'])
            ->getMock();
        $app->expects($this->once())->method('redirect')->with('login');
        $app->expects($this->never())->method('halt');

        (new SuperuserMiddleware($app, $auth))->before([]);
    }
}
