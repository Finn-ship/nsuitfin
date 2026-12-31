<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AuthService;
use App\Service\AdminTokenService;
use App\Service\CsrfToken;
use flight\Engine;

final class AdminController
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    /** @var AdminTokenService */
    private $tokens;

    /** @var CsrfToken */
    private $csrf;

    public function __construct(Engine $app, AuthService $auth, AdminTokenService $tokens, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->tokens = $tokens;
        $this->csrf = $csrf;
    }

    public function index(): void
    {
        $this->app->render('admin/home', [
            'user' => $this->auth->currentUser(),
        ]);
    }

    public function codes(): void
    {
        $query = $this->app->request()->query->getData();
        $this->renderCodes([], null, ($query['created'] ?? null) === '1');
    }

    public function generateCodes(): void
    {
        if (!$this->csrf->isValid($this->postString('_csrf'))) {
            $this->renderCodes(['general' => 'Votre session a expiré. Rechargez la page puis réessayez.'], null, false, 419);
            return;
        }

        $rawCount = $this->app->request()->data->nbr_jeton ?? null;
        $tokenCount = filter_var($rawCount, FILTER_VALIDATE_INT);
        if ($tokenCount === false || $tokenCount < 1 || $tokenCount > 1000000) {
            $this->renderCodes(['nbr_jeton' => 'Saisissez un nombre entre 1 et 1 000 000.'], is_scalar($rawCount) ? (string) $rawCount : null);
            return;
        }

        $this->tokens->generateCodes($tokenCount);
        $this->app->redirect('ad/ad/ns/codes?created=1');
    }

    /** @param array<string,string> $errors */
    private function renderCodes(array $errors, ?string $tokenCount = null, bool $created = false, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('admin/codes', [
            'codes' => $this->tokens->availableCodes(),
            'errors' => $errors,
            'token_count' => $tokenCount ?? '1',
            'created' => $created,
        ]);
    }

    private function postString(string $key): string
    {
        $value = $this->app->request()->data->{$key} ?? '';
        return is_string($value) ? $value : '';
    }
}
