<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AuthService;
use App\Service\CsrfToken;
use App\Service\EntityService;
use App\Service\ExerciseService;
use flight\Engine;
use PDOException;

final class ExerciseController
{
    /** @var Engine */ private $app;
    /** @var AuthService */ private $auth;
    /** @var EntityService */ private $entities;
    /** @var ExerciseService */ private $exercises;
    /** @var CsrfToken */ private $csrf;

    public function __construct(Engine $app, AuthService $auth, EntityService $entities, ExerciseService $exercises, CsrfToken $csrf)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->entities = $entities;
        $this->exercises = $exercises;
        $this->csrf = $csrf;
    }

    /** @param string|int $entityId */
    public function index($entityId): void
    {
        $context = $this->context((int) $entityId);
        if ($context === null) return;
        $query = $this->app->request()->query->getData();
        $this->app->render('exercises/index', ['entity' => $context['entity'], 'exercises' => $this->exercises->listForEntity((int) $entityId), 'created' => ($query['created'] ?? null) === '1', 'updated' => ($query['updated'] ?? null) === '1']);
    }

    /** @param string|int $entityId */
    public function createForm($entityId): void
    {
        if ($this->context((int) $entityId) === null) return;
        $this->renderForm((int) $entityId, $this->emptyValues(), [], false);
    }

    /** @param string|int $entityId */
    public function store($entityId): void
    {
        $entityId = (int) $entityId;
        if ($this->context($entityId) === null) return;
        if (!$this->validCsrf()) { $this->renderForm($entityId, $this->emptyValues(), ['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], false, 419); return; }
        [$values, $errors] = $this->validate($entityId);
        /** @var array{code:string,start_date:string,end_date:string,archived:int} $values */
        if ($errors !== []) { $this->renderForm($entityId, $values, $errors, false); return; }
        try { $this->exercises->create($entityId, $values); }
        catch (PDOException $exception) { $this->renderForm($entityId, $values, ['code' => 'Ce code est déjà utilisé pour cette entité.'], false); return; }
        $this->app->redirect('entities/' . $entityId . '/exercises?created=1');
    }

    /**
     * @param string|int $entityId
     * @param string|int $id
     */
    public function edit($entityId, $id): void
    {
        $entityId = (int) $entityId;
        if ($this->context($entityId) === null) return;
        $exercise = $this->exercises->find((int) $id, $entityId);
        if ($exercise === null) { $this->notFound(); return; }
        $this->renderForm($entityId, $this->formValues($exercise), [], true, 200, (int) $id);
    }

    /**
     * @param string|int $entityId
     * @param string|int $id
     */
    public function update($entityId, $id): void
    {
        $entityId = (int) $entityId; $id = (int) $id;
        if ($this->context($entityId) === null) return;
        $exercise = $this->exercises->find($id, $entityId);
        if ($exercise === null) { $this->notFound(); return; }
        if (!$this->validCsrf()) { $this->renderForm($entityId, $this->formValues($exercise), ['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], true, 419, $id); return; }
        [$values, $errors] = $this->validate($entityId, $id);
        /** @var array{code:string,start_date:string,end_date:string,archived:int} $values */
        if ($errors !== []) { $this->renderForm($entityId, $values, $errors, true, 200, $id); return; }
        try { if (!$this->exercises->update($id, $entityId, $values)) { $this->notFound(); return; } }
        catch (PDOException $exception) { $this->renderForm($entityId, $values, ['code' => 'Ce code est déjà utilisé pour cette entité.'], true, 200, $id); return; }
        $this->app->redirect('entities/' . $entityId . '/exercises?updated=1');
    }

    /** @return array<string,mixed>|null */
    private function context(int $entityId): ?array
    {
        $user = $this->auth->currentUser();
        if ($user === null) { $this->app->redirect('login'); return null; }
        $entity = $this->entities->findForUser($entityId, (int) $user['id'], (int) $user['organization_id']);
        if ($entity === null) { $this->notFound(); return null; }
        return ['entity' => $entity];
    }

    /** @return array{code:string,start_date:string,end_date:string,archived:int} */
    private function emptyValues(): array { return ['code' => '', 'start_date' => '', 'end_date' => '', 'archived' => 0]; }
    /**
     * @param array<string,mixed> $row
     * @return array{code:string,start_date:string,end_date:string,archived:int}
     */
    private function formValues(array $row): array { return ['code' => (string) $row['code'], 'start_date' => (string) $row['start_date'], 'end_date' => (string) $row['end_date'], 'archived' => (int) $row['archived']]; }

    /** @return array{0:array{code:string,start_date:string,end_date:string,archived:int},1:array<string,string>} */
    private function validate(int $entityId, ?int $exceptId = null): array
    {
        $archived = $this->post('archived');
        $values = ['code' => $this->post('code'), 'start_date' => $this->post('start_date'), 'end_date' => $this->post('end_date'), 'archived' => $archived === '1' ? 1 : 0];
        $errors = [];
        if ($archived !== '0' && $archived !== '1') $errors['archived'] = 'Choisissez un état valide.';
        if ($values['code'] === '' || strlen($values['code']) > 64) $errors['code'] = 'Saisissez un code de 1 à 64 caractères.';
        elseif ($this->exercises->codeExists($entityId, $values['code'], $exceptId)) $errors['code'] = 'Ce code est déjà utilisé pour cette entité.';
        foreach (['start_date', 'end_date'] as $field) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $values[$field]);
            if ($date === false || $date->format('Y-m-d') !== $values[$field]) $errors[$field] = 'Saisissez une date valide.';
        }
        if (!isset($errors['start_date']) && !isset($errors['end_date']) && $values['start_date'] > $values['end_date']) $errors['end_date'] = 'La date de fin doit être postérieure ou égale à la date de début.';
        return [$values, $errors];
    }

    /**
     * @param array{code:string,start_date:string,end_date:string,archived:int} $values
     * @param array<string,string> $errors
     */
    private function renderForm(int $entityId, array $values, array $errors, bool $editing, int $status = 200, ?int $id = null): void
    {
        $this->app->response()->status($status);
        $this->app->render('exercises/form', ['entity_id' => $entityId, 'exercise_id' => $id, 'values' => $values, 'errors' => $errors, 'editing' => $editing]);
    }
    private function post(string $key): string { $value = $this->app->request()->data->{$key} ?? ''; return is_string($value) ? trim($value) : ''; }
    private function validCsrf(): bool { return $this->csrf->isValid($this->post('_csrf')); }
    private function notFound(): void { $this->app->response()->status(404); $this->app->render('entities/not-found', []); }
}
