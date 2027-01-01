<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine $app
 * @var \App\Utils\Config $config
 */

use App\Controller\HomeController;
use App\Controller\PostController;
use App\Controller\AuthController;
use App\Controller\DashboardController;
use App\Controller\SettingsController;
use App\Controller\EntityController;
use App\Controller\ExerciseController;
use App\Controller\AdminController;
use App\Controller\SubscriptionController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Middleware\SuperuserMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/doc', [HomeController::class, 'documentation']);
    $router->get('/a-propos', [HomeController::class, 'about']);

    // Posts demo requires SimplePdo (PostController). Skip when DB is disabled.
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/register', [AuthController::class, 'registerForm']);
        $router->post('/register', [AuthController::class, 'register']);
        $router->get('/login', [AuthController::class, 'loginForm']);
        $router->post('/login', [AuthController::class, 'login']);
        $router->post('/logout', [AuthController::class, 'logout']);
        $router->get('/accueil', [DashboardController::class, 'index']);
        $router->get('/abonnement', [SubscriptionController::class, 'index']);
        $router->post('/abonnement', [SubscriptionController::class, 'redeem']);
        $router->group('/ad/ad/ns', function (Router $router) {
            $router->get('/accueil', [AdminController::class, 'index']);
            $router->get('/codes', [AdminController::class, 'codes']);
            $router->post('/codes', [AdminController::class, 'generateCodes']);
        }, [SuperuserMiddleware::class]);
        $router->get('/settings', [SettingsController::class, 'index']);
        $router->post('/settings/profile', [SettingsController::class, 'updateProfile']);
        $router->post('/settings/password', [SettingsController::class, 'changePassword']);
        $router->get('/entities', [EntityController::class, 'index']);
        $router->get('/entities/create', [EntityController::class, 'createForm']);
        $router->post('/entities', [EntityController::class, 'store']);
        $router->get('/entities/@id:[0-9]+/edit', [EntityController::class, 'edit']);
        $router->post('/entities/@id:[0-9]+', [EntityController::class, 'update']);
        $router->get('/entities/@entityId:[0-9]+/exercises', [ExerciseController::class, 'index']);
        $router->post('/entities/@entityId:[0-9]+/exercises/analyze', [ExerciseController::class, 'analyze']);
        $router->get('/entities/@entityId:[0-9]+/exercises/create', [ExerciseController::class, 'createForm']);
        $router->get('/entities/@entityId:[0-9]+/exercises/requirements', [ExerciseController::class, 'requirements']);
        $router->post('/entities/@entityId:[0-9]+/exercises', [ExerciseController::class, 'store']);
        $router->get('/entities/@entityId:[0-9]+/exercises/@id:[0-9]+/import', [ExerciseController::class, 'importForm']);
        $router->post('/entities/@entityId:[0-9]+/exercises/@id:[0-9]+/import', [ExerciseController::class, 'import']);
        $router->get('/entities/@entityId:[0-9]+/exercises/@id:[0-9]+/data', [ExerciseController::class, 'dataForm']);
        $router->post('/entities/@entityId:[0-9]+/exercises/@id:[0-9]+/data', [ExerciseController::class, 'saveData']);
        $router->get('/entities/@entityId:[0-9]+/exercises/@id:[0-9]+/template/@format:[a-zA-Z0-9]+', [ExerciseController::class, 'template']);
        $router->get('/entities/@entityId:[0-9]+/exercises/@id:[0-9]+/edit', [ExerciseController::class, 'edit']);
        $router->post('/entities/@entityId:[0-9]+/exercises/@id:[0-9]+', [ExerciseController::class, 'update']);

        $router->get('/posts', [PostController::class, 'index']);
        $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);

        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });
    }
}, [SecurityHeadersMiddleware::class]);
