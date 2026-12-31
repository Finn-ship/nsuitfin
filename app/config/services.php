<?php

/**
 * Services + Dice DI wiring.
 *
 * Bootstrap (web) provides:
 *   @var \flight\Engine $app
 *   @var \App\Utils\Config      $config
 *   @var string                 $projectRoot
 *   @var string                 $ds
 *   @var string                 $nonce
 *
 * Runway 1.x also requires this file after loading config.php, with $config as
 * the raw array and no $app. Skip full wiring in that CLI context.
 */

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Service\AuthService;
use App\Service\AdminTokenService;
use App\Service\SubscriptionService;
use App\Service\AccountSettingsService;
use App\Service\CsrfToken;
use App\Service\PasswordHasher;
use App\Service\EntityService;
use App\Service\AnalysisCalculator;
use App\Service\FinanceToolkitBridge;
use Dice\Dice;
use flight\database\SimplePdo;
use flight\debug\tracy\TracyExtensionLoader;
use flight\Engine;
use flight\Session;
use Tracy\Debugger;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

// Runway loads config.php then services.php for config:get/set. No Engine yet.
if (!isset($app) || !($app instanceof Engine) || !($config instanceof Config)) {
    return;
}

// ---------------------------------------------------------------------------
// Tracy
// ---------------------------------------------------------------------------
$logDir = $projectRoot . $ds . 'app' . $ds . 'log';
if (!is_dir($logDir)) {
    mkdir($logDir, 0775, true);
}

if ($config->isDebug()) {
    Debugger::enable(Debugger::Development);
} else {
    Debugger::enable(Debugger::Production);
}
Debugger::$logDirectory = $logDir;
Debugger::$strictMode = true;

if (Debugger::$showBar === true && PHP_SAPI !== 'cli' && class_exists(TracyExtensionLoader::class)) {
    new TracyExtensionLoader($app);
}

// ---------------------------------------------------------------------------
// Database (SimplePdo) — optional if driver is empty
// ---------------------------------------------------------------------------
$db = null;
if (DatabaseFactory::isEnabled($config)) {
    $db = DatabaseFactory::create($config);
    // Optional Flight::db() for ecosystem code; app layer should inject SimplePdo
    $app->map('db', function () use ($db) {
        return $db;
    });
}

// ---------------------------------------------------------------------------
// Twig
// ---------------------------------------------------------------------------
$viewsPath = $projectRoot . $ds . 'app' . $ds . 'views';
$twigCache = $projectRoot . $ds . 'app' . $ds . 'cache' . $ds . 'twig';
if (!is_dir($twigCache)) {
    mkdir($twigCache, 0775, true);
}

$loader = new FilesystemLoader($viewsPath);
$twig = new Environment($loader, [
    'cache' => $config->isDebug() ? false : $twigCache,
    'debug' => $config->isDebug(),
    'auto_reload' => $config->isDebug(),
]);

$twig->addGlobal('csp_nonce', $nonce);
$twig->addGlobal('app_env', $config->env());
// Always trailing slash so {{ base_url }}posts joins correctly under subpaths
$twig->addGlobal('base_url', $config->baseUrl());

// Map Flight render → Twig (single documented view path)
$app->map('render', function (string $template, array $data = []) use ($app, $twig) {
    // Allow "welcome" or "welcome.twig"
    if (substr($template, -5) !== '.twig') {
        $template .= '.twig';
    }
    $app->response()->write($twig->render($template, $data));
});

// ---------------------------------------------------------------------------
// Session (flightphp/session)
// ---------------------------------------------------------------------------
$sessionOptions = [
    'prefix' => (string) $config->get('session.prefix', 'flight_sess_'),
    'auto_commit' => true,
];
$savePath = $config->get('session.save_path');
if ($savePath !== null && $savePath !== '') {
    $sessionOptions['save_path'] = (string) $savePath;
}
if (session_status() === PHP_SESSION_NONE) {
    session_name('nsuitfin_session');
    $sessionEnv = strtolower($config->env());
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $config->baseUrl(),
        'secure' => !in_array($sessionEnv, ['development', 'local', 'testing'], true),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
// Defer session start on CLI
if (PHP_SAPI === 'cli') {
    $sessionOptions['start_session'] = false;
}
$session = new Session($sessionOptions);
$csrfToken = new CsrfToken($session);
$passwordHasher = new PasswordHasher();
$twig->addGlobal('csrf_token', $csrfToken->getToken());
$twig->addGlobal('auth_user_name', $session->get('full_name'));
$twig->addGlobal('is_authenticated', (int) $session->get('user_id', 0) > 0);

// ---------------------------------------------------------------------------
// Dice + Engine substitutions (required — see Flight DI docs)
// ---------------------------------------------------------------------------
$container = new Dice();

// Critical: reuse the same Engine instance; do not construct a new one
$substitutions = [
    Engine::class => $app,
    Config::class => $config,
    Environment::class => $twig,
    Session::class => $session,
    PasswordHasher::class => $passwordHasher,
    AnalysisCalculator::class => new FinanceToolkitBridge(),
];

if ($db instanceof SimplePdo) {
    $substitutions[SimplePdo::class] = $db;
    $substitutions[AuthService::class] = new AuthService($db, $session, $passwordHasher);
    $substitutions[AdminTokenService::class] = new AdminTokenService($db);
    $substitutions[SubscriptionService::class] = new SubscriptionService($db);
    $substitutions[AccountSettingsService::class] = new AccountSettingsService($db, $session, $passwordHasher);
    $substitutions[EntityService::class] = new EntityService($db);
    $substitutions[CsrfToken::class] = $csrfToken;
}

$container = $container->addRule('*', [
    'substitutions' => $substitutions,
]);

// Shared rules for classes resolved by name (belt + suspenders)
$container = $container->addRule(Config::class, ['shared' => true]);
$container = $container->addRule(Environment::class, ['shared' => true]);
$container = $container->addRule(Session::class, ['shared' => true]);
$container = $container->addRule(AnalysisCalculator::class, ['shared' => true]);
if ($db instanceof SimplePdo) {
    $container = $container->addRule(SimplePdo::class, ['shared' => true]);
    $container = $container->addRule(AuthService::class, ['shared' => true]);
    $container = $container->addRule(AdminTokenService::class, ['shared' => true]);
    $container = $container->addRule(SubscriptionService::class, ['shared' => true]);
    $container = $container->addRule(AccountSettingsService::class, ['shared' => true]);
    $container = $container->addRule(EntityService::class, ['shared' => true]);
    $container = $container->addRule(PasswordHasher::class, ['shared' => true]);
    $container = $container->addRule(CsrfToken::class, ['shared' => true]);
}

$app->registerContainerHandler(function ($class, $params) use ($container) {
    return $container->create($class, $params);
});

// Helper for non-route code: $app->make(SomeClass::class)
$app->map('make', function ($class, $params = []) use ($container) {
    return $container->create($class, $params);
});
