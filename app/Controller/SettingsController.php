<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AccountSettingsService;
use App\Service\AuthService;
use App\Service\CsrfToken;
use App\Service\PasswordHasher;
use flight\Engine;

final class SettingsController
{
    /** @var Engine */
    private $app;
    /** @var AuthService */
    private $auth;
    /** @var AccountSettingsService */
    private $settings;
    /** @var CsrfToken */
    private $csrf;
    /** @var PasswordHasher */
    private $passwordHasher;

    public function __construct(Engine $app, AuthService $auth, AccountSettingsService $settings, CsrfToken $csrf, PasswordHasher $passwordHasher)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->settings = $settings;
        $this->csrf = $csrf;
        $this->passwordHasher = $passwordHasher;
    }

    public function index(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $query = $this->app->request()->query->getData();
        $this->render($user, [], [], ($query['profile'] ?? null) === 'updated', ($query['password'] ?? null) === 'updated');
    }

    public function updateProfile(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        if (!$this->validCsrf()) {
            $this->render($user, ['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], [], false, false, 419);
            return;
        }

        $fullName = $this->postString('full_name');
        $errors = [];
        if ($fullName === '' || $this->length($fullName) > 120) {
            $errors['full_name'] = 'Indiquez votre nom (120 caractères maximum).';
        }
        if ($errors !== []) {
            $this->render($user, $errors, ['full_name' => $fullName]);
            return;
        }

        if (!$this->settings->updateProfile((int) $user['id'], (int) $user['organization_id'], $fullName)) {
            $this->app->redirect('login');
            return;
        }
        $this->app->redirect('settings?profile=updated#profile');
    }

    public function changePassword(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        if (!$this->validCsrf()) {
            $this->render($user, ['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], [], false, false, 419);
            return;
        }

        $currentPassword = $this->postRawString('current_password');
        $newPassword = $this->postRawString('new_password');
        $confirmation = $this->postRawString('password_confirmation');
        $errors = [];
        if ($currentPassword === '') {
            $errors['current_password'] = 'Saisissez votre mot de passe actuel.';
        }
        if ($this->length($newPassword) < 12) {
            $errors['new_password'] = 'Choisissez au moins 12 caractères.';
        } elseif ($this->length($newPassword) > 128 || strlen($newPassword) > $this->passwordHasher->maxInputBytes()) {
            $errors['new_password'] = 'Le mot de passe dépasse la longueur autorisée.';
        }
        if ($newPassword !== $confirmation) {
            $errors['password_confirmation'] = 'Les mots de passe ne correspondent pas.';
        }
        if ($errors !== []) {
            $this->render($user, [], [], false, false, 200, $errors);
            return;
        }

        if (!$this->settings->changePassword((int) $user['id'], (int) $user['organization_id'], $currentPassword, $newPassword)) {
            $this->render($user, [], [], false, false, 200, ['current_password' => 'Le mot de passe actuel est incorrect.']);
            return;
        }
        $this->app->redirect('settings?password=updated#password');
    }

    /** @return array<string,mixed>|null */
    private function requireUser(): ?array
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            $this->app->redirect('login');
            return null;
        }
        return $user;
    }

    private function validCsrf(): bool
    {
        return $this->csrf->isValid($this->postRawString('_csrf'));
    }

    /**
     * @param array<string,mixed> $user
     * @param array<string,string> $profileErrors
     * @param array<string,string> $profileValues
     * @param array<string,string> $passwordErrors
     */
    private function render(array $user, array $profileErrors = [], array $profileValues = [], bool $profileUpdated = false, bool $passwordUpdated = false, int $status = 200, array $passwordErrors = []): void
    {
        $this->app->response()->status($status);
        $this->app->render('settings/account', [
            'user' => $user,
            'profile_errors' => $profileErrors,
            'profile_values' => $profileValues,
            'password_errors' => $passwordErrors,
            'profile_updated' => $profileUpdated,
            'password_updated' => $passwordUpdated,
        ]);
    }

    private function postString(string $key): string
    {
        return trim($this->postRawString($key));
    }

    private function postRawString(string $key): string
    {
        $value = $this->app->request()->data->{$key} ?? '';
        return is_string($value) ? $value : '';
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}
