<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AuthService;
use App\Service\CsrfToken;
use App\Service\PasswordHasher;
use flight\Engine;

final class AuthController
{
    /** @var Engine */
    private $app;

    /** @var AuthService */
    private $auth;

    /** @var CsrfToken */
    private $csrf;

    /** @var PasswordHasher */
    private $passwordHasher;

    public function __construct(Engine $app, AuthService $auth, CsrfToken $csrf, PasswordHasher $passwordHasher)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->csrf = $csrf;
        $this->passwordHasher = $passwordHasher;
    }

    public function registerForm(): void
    {
        if ($this->auth->currentUser() !== null) {
            $this->app->redirect('dashboard');
            return;
        }

        $this->renderRegister();
    }

    public function register(): void
    {
        if (!$this->validCsrf()) {
            $this->renderRegister(['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], [], 419);
            return;
        }

        $organizationName = $this->postString('organization_name');
        $fullName = $this->postString('full_name');
        $email = strtolower($this->postString('email'));
        $password = $this->postRawString('password');
        $passwordConfirmation = $this->postRawString('password_confirmation');
        $errors = [];

        if ($organizationName === '' || $this->length($organizationName) > 120) {
            $errors['organization_name'] = 'Indiquez le nom de votre entreprise (120 caractères maximum).';
        }
        if ($fullName === '' || $this->length($fullName) > 120) {
            $errors['full_name'] = 'Indiquez votre nom (120 caractères maximum).';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            $errors['email'] = 'Indiquez une adresse courriel valide.';
        }
        if ($this->length($password) < 12) {
            $errors['password'] = 'Choisissez un mot de passe d’au moins 12 caractères.';
        } elseif ($this->length($password) > 128) {
            $errors['password'] = 'Le mot de passe ne peut pas dépasser 128 caractères.';
        } elseif (strlen($password) > $this->passwordHasher->maxInputBytes()) {
            $errors['password'] = 'Le mot de passe est trop long pour l’algorithme de stockage utilisé.';
        }
        if ($password !== $passwordConfirmation) {
            $errors['password_confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        $form = [
            'organization_name' => $organizationName,
            'full_name' => $fullName,
            'email' => $email,
        ];

        if ($errors !== []) {
            $this->renderRegister($errors, $form);
            return;
        }

        if (!$this->auth->register($organizationName, $fullName, $email, $password)) {
            $this->renderRegister(['email' => 'Un compte existe déjà avec cette adresse courriel.'], $form);
            return;
        }

        $this->app->redirect('dashboard');
    }

    public function loginForm(): void
    {
        if ($this->auth->currentUser() !== null) {
            $this->app->redirect('dashboard');
            return;
        }

        $this->renderLogin();
    }

    public function login(): void
    {
        if (!$this->validCsrf()) {
            $this->renderLogin(['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], '', 419);
            return;
        }

        $email = strtolower($this->postString('email'));
        $password = $this->postRawString('password');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || !$this->auth->login($email, $password)) {
            $this->renderLogin(['general' => 'Adresse courriel ou mot de passe invalide.'], $email);
            return;
        }

        $this->app->redirect('dashboard');
    }

    public function logout(): void
    {
        if (!$this->validCsrf()) {
            $this->app->response()->status(419);
            $this->app->render('auth/session-expired', []);
            return;
        }

        $this->auth->logout();
        $this->app->redirect('login');
    }

    private function validCsrf(): bool
    {
        return $this->csrf->isValid($this->postRawString('_csrf'));
    }

    /**
     * @param array<string,string> $errors
     * @param array<string,string> $form
     */
    private function renderRegister(array $errors = [], array $form = [], int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('auth/register', [
            'errors' => $errors,
            'form' => $form,
        ]);
    }

    /** @param array<string,string> $errors */
    private function renderLogin(array $errors = [], string $email = '', int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('auth/login', [
            'errors' => $errors,
            'email' => $email,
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
