<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AuthService;
use App\Service\CsrfToken;
use App\Service\SubscriptionService;
use flight\Engine;

final class SubscriptionController
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    /** @var SubscriptionService */
    private $subscriptions;

    /** @var CsrfToken */
    private $csrf;

    public function __construct(Engine $app, AuthService $auth, SubscriptionService $subscriptions, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->subscriptions = $subscriptions;
        $this->csrf = $csrf;
    }

    public function index(): void
    {
        $user = $this->requireRegularUser();
        if ($user === null) {
            return;
        }
        $query = $this->app->request()->query->getData();
        $added = filter_var($query['jetons_ajoutes'] ?? null, FILTER_VALIDATE_INT);
        $this->render((int) $user['id'], null, $added !== false && $added !== null && $added > 0 ? $added : null);
    }

    public function redeem(): void
    {
        $user = $this->requireRegularUser();
        if ($user === null) {
            return;
        }
        if (!$this->csrf->isValid($this->postString('_csrf'))) {
            $this->render((int) $user['id'], 'Votre session a expiré. Rechargez la page puis réessayez.', null, 419);
            return;
        }

        $code = strtoupper(trim($this->postString('code')));
        $added = $this->subscriptions->redeemCode((int) $user['id'], $code);
        if ($added === null) {
            $this->render((int) $user['id'], 'Ce code est invalide ou a déjà été utilisé.');
            return;
        }

        $this->app->redirect('abonnement?jetons_ajoutes=' . $added);
    }

    /** @return array<string,mixed>|null */
    private function requireRegularUser(): ?array
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->redirect('login');
            return null;
        }
        if ((int) ($user['superuser'] ?? 0) === 1) {
            $this->app->redirect('ad/ad/ns/accueil');
            return null;
        }
        return $user;
    }

    private function postString(string $key): string
    {
        $value = $this->app->request()->data->{$key} ?? '';
        return is_string($value) ? $value : '';
    }

    private function render(int $userId, ?string $error, ?int $added = null, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('subscription/index', [
            'balance' => $this->subscriptions->balanceForUser($userId),
            'history' => $this->subscriptions->codeHistoryForUser($userId),
            'error' => $error,
            'added' => $added,
        ]);
    }
}
