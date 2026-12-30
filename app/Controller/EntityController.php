<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AuthService;
use App\Service\CsrfToken;
use App\Service\EntityService;
use flight\Engine;

final class EntityController
{
    /** @var Engine */
    private $app;
    /** @var AuthService */
    private $auth;
    /** @var EntityService */
    private $entities;
    /** @var CsrfToken */
    private $csrf;

    /** @var array<string,string> */
    private $currencies = [
        'MGA' => 'MGA — Ariary malgache',
        'EUR' => 'EUR — Euro',
        'USD' => 'USD — Dollar américain',
        'GBP' => 'GBP — Livre sterling',
        'CHF' => 'CHF — Franc suisse',
        'CAD' => 'CAD — Dollar canadien',
        'AUD' => 'AUD — Dollar australien',
        'JPY' => 'JPY — Yen japonais',
        'CNY' => 'CNY — Yuan chinois',
        'XOF' => 'XOF — Franc CFA (BCEAO)',
        'XAF' => 'XAF — Franc CFA (BEAC)',
        'ZAR' => 'ZAR — Rand sud-africain',
    ];

    public function __construct(Engine $app, AuthService $auth, EntityService $entities, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->entities = $entities;
        $this->csrf = $csrf;
    }

    public function index(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $query = $this->app->request()->query->getData();
        $this->app->render('entities/index', [
            'entities' => $this->entities->listForUser((int) $user['id'], (int) $user['organization_id']),
            'created' => ($query['created'] ?? null) === '1',
            'updated' => ($query['updated'] ?? null) === '1',
        ]);
    }

    public function createForm(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $this->renderForm($this->emptyValues(), [], false);
    }

    public function store(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        if (!$this->validCsrf()) {
            $this->renderForm($this->emptyValues(), ['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], false, 419);
            return;
        }

        [$values, $errors] = $this->validatedForm();
        if ($errors !== []) {
            $this->renderForm($values, $errors, false);
            return;
        }

        $id = $this->entities->create((int) $user['id'], (int) $user['organization_id'], $values);
        $this->app->redirect('entities?created=1');
    }

    /** @param string|int $id */
    public function edit($id): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $entity = $this->entities->findForUser((int) $id, (int) $user['id'], (int) $user['organization_id']);
        if ($entity === null) {
            $this->renderNotFound();
            return;
        }
        $this->renderForm($this->formValues($entity), [], true, 200, $entity);
    }

    /** @param string|int $id */
    public function update($id): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }
        $entityId = (int) $id;
        $entity = $this->entities->findForUser($entityId, (int) $user['id'], (int) $user['organization_id']);
        if ($entity === null) {
            $this->renderNotFound();
            return;
        }
        if (!$this->validCsrf()) {
            $this->renderForm($this->formValues($entity), ['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], true, 419, $entity);
            return;
        }

        [$values, $errors] = $this->validatedForm();
        if ($errors !== []) {
            $this->renderForm($values, $errors, true, 200, $entity);
            return;
        }
        if (!$this->entities->update($entityId, (int) $user['id'], (int) $user['organization_id'], $values)) {
            $this->renderNotFound();
            return;
        }
        $this->app->redirect('entities?updated=1');
    }

    /** @return array<string,string|null> */
    private function emptyValues(): array
    {
        return [
            'name' => '', 'sector' => '', 'legal_form' => '', 'address' => '', 'country' => '',
            'nif' => '', 'stat' => '', 'rcs' => '', 'currency' => 'MGA',
        ];
    }

    /**
     * @param array<string,mixed> $entity
     * @return array<string,string|null>
     */
    private function formValues(array $entity): array
    {
        $values = [];
        foreach (array_keys($this->emptyValues()) as $field) {
            $values[$field] = isset($entity[$field]) ? (string) $entity[$field] : '';
        }
        return $values;
    }

    /** @return array{0:array<string,string|null>,1:array<string,string>} */
    private function validatedForm(): array
    {
        $values = $this->emptyValues();
        foreach (array_keys($values) as $field) {
            $raw = $this->postString($field);
            $values[$field] = in_array($field, ['country', 'currency'], true) ? strtoupper($raw) : $raw;
        }
        $errors = [];

        foreach (['name' => 160, 'sector' => 120, 'legal_form' => 120, 'address' => 2000] as $field => $maxLength) {
            $value = (string) $values[$field];
            if ($value === '') {
                $errors[$field] = 'Ce champ est obligatoire.';
            } elseif ($this->length($value) > $maxLength) {
                $errors[$field] = 'La valeur dépasse la longueur autorisée.';
            }
        }
        if (preg_match('/^[A-Z]{2}$/', (string) $values['country']) !== 1) {
            $errors['country'] = 'Saisissez le code pays ISO 3166-1 alpha-2 (par exemple MG).';
        }
        foreach (['nif', 'stat', 'rcs'] as $field) {
            if ($this->length((string) $values[$field]) > 64) {
                $errors[$field] = '64 caractères maximum.';
            } elseif ($values[$field] === '') {
                $values[$field] = null;
            }
        }
        if (!isset($this->currencies[(string) $values['currency']])) {
            $errors['currency'] = 'Sélectionnez une devise proposée.';
        }
        return [$values, $errors];
    }

    /**
     * @param array<string,string|null> $values
     * @param array<string,string> $errors
     * @param array<string,mixed> $entity
     */
    private function renderForm(array $values, array $errors, bool $editing, int $status = 200, array $entity = []): void
    {
        $this->app->response()->status($status);
        $this->app->render('entities/form', [
            'values' => $values,
            'errors' => $errors,
            'editing' => $editing,
            'entity_id' => isset($entity['id']) ? (int) $entity['id'] : null,
            'currencies' => $this->currencies,
        ]);
    }

    private function renderNotFound(): void
    {
        $this->app->response()->status(404);
        $this->app->render('entities/not-found', []);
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
        return $this->csrf->isValid($this->postString('_csrf'));
    }

    private function postString(string $key): string
    {
        $value = $this->app->request()->data->{$key} ?? '';
        return is_string($value) ? trim($value) : '';
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}
