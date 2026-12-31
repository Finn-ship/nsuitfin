<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AuthService;
use App\Service\ExerciseAnalysisService;
use App\Service\CsrfToken;
use App\Service\EntityService;
use App\Service\ExerciseImportService;
use App\Service\ExerciseService;
use App\Service\ExerciseTemplateService;
use App\Service\SubscriptionService;
use flight\Engine;
use flight\net\UploadedFile;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class ExerciseController
{
    /** @var Engine */ private $app;
    /** @var AuthService */ private $auth;
    /** @var EntityService */ private $entities;
    /** @var ExerciseService */ private $exercises;
    /** @var ExerciseAnalysisService */ private $analysis;
    /** @var ExerciseImportService */ private $imports;
    /** @var ExerciseTemplateService */ private $templates;
    /** @var CsrfToken */ private $csrf;
    /** @var SubscriptionService */ private $subscriptions;

    public function __construct(Engine $app, AuthService $auth, EntityService $entities, ExerciseService $exercises, ExerciseAnalysisService $analysis, ExerciseImportService $imports, ExerciseTemplateService $templates, CsrfToken $csrf, SubscriptionService $subscriptions)
    {
        $this->app = $app;
        $this->auth = $auth;
        $this->entities = $entities;
        $this->exercises = $exercises;
        $this->analysis = $analysis;
        $this->imports = $imports;
        $this->templates = $templates;
        $this->csrf = $csrf;
        $this->subscriptions = $subscriptions;
    }

    /** @param string|int $entityId */
    public function index($entityId): void
    {
        $context = $this->context((int) $entityId);
        if ($context === null) return;
        $this->renderExerciseIndex((int) $entityId, $context['entity']);
    }

    /** @param string|int $entityId */
    public function analyze($entityId): void
    {
        $entityId = (int) $entityId;
        $context = $this->context($entityId);
        if ($context === null) return;

        if (!$this->validCsrf()) {
            $this->renderExerciseIndex($entityId, $context['entity'], 'Votre session a expiré. Rechargez la page puis réessayez.', 419);
            return;
        }

        $requestData = $this->app->request()->data->getData();
        $submittedIds = $requestData['exercise_ids'] ?? null;
        if (!is_array($submittedIds)) {
            $this->renderExerciseIndex($entityId, $context['entity'], 'Sélectionnez au moins deux exercices.', 422);
            return;
        }

        $exerciseIds = [];
        foreach ($submittedIds as $submittedId) {
            if ((!is_string($submittedId) && !is_int($submittedId)) || !ctype_digit((string) $submittedId)) {
                $this->renderExerciseIndex($entityId, $context['entity'], 'La sélection d’exercices est invalide.', 422);
                return;
            }
            $exerciseIds[] = (int) $submittedId;
        }
        $exerciseIds = array_values(array_unique($exerciseIds));
        if (count($exerciseIds) < 2) {
            $this->renderExerciseIndex($entityId, $context['entity'], 'Sélectionnez au moins deux exercices.', 422);
            return;
        }

        $requiredTokens = count($exerciseIds);
        $userId = (int) $context['user']['id'];
        $availableTokens = $this->subscriptions->balanceForUser($userId);
        if ($availableTokens < $requiredTokens) {
            $this->renderExerciseIndex(
                $entityId,
                $context['entity'],
                'Solde insuffisant : cette analyse nécessite ' . $requiredTokens . ' jetons (' . $requiredTokens . ' exercices sélectionnés), votre solde est de ' . $availableTokens . '.',
                402
            );
            return;
        }

        try {
            $dashboard = $this->analysis->analyze($entityId, $exerciseIds);
        } catch (InvalidArgumentException $exception) {
            $this->renderExerciseIndex($entityId, $context['entity'], $exception->getMessage(), 422);
            return;
        } catch (RuntimeException $exception) {
            $this->renderExerciseIndex($entityId, $context['entity'], 'Le tableau de bord n’a pas pu être généré. Réessayez; si le problème persiste, contactez votre administrateur.', 503);
            return;
        }

        try {
            $consumed = $this->subscriptions->consumeForAnalysis($userId, $requiredTokens);
        } catch (PDOException $exception) {
            $this->renderExerciseIndex(
                $entityId,
                $context['entity'],
                'Le résultat a été calculé, mais les jetons n’ont pas pu être enregistrés. Rechargez puis réessayez.',
                503
            );
            return;
        }
        if (!$consumed) {
            $availableTokens = $this->subscriptions->balanceForUser($userId);
            $this->renderExerciseIndex(
                $entityId,
                $context['entity'],
                'Le solde a changé pendant l’analyse. Aucun jeton n’a été consommé; solde actuel : ' . $availableTokens . '.',
                402
            );
            return;
        }

        $this->app->render('exercises/analysis', [
            'entity' => $context['entity'],
            'exercises' => $dashboard['exercises'],
            'analyses' => $dashboard['analyses'],
            'tokens_consumed' => $requiredTokens,
            'token_balance' => $this->subscriptions->balanceForUser($userId),
        ]);
    }

    /** @param string|int $entityId */
    public function createForm($entityId): void
    {
        if ($this->context((int) $entityId) === null) return;
        $this->renderForm((int) $entityId, $this->emptyValues(), [], false, 200, null, $this->queryOptionIds());
    }

    /** @param string|int $entityId */
    public function requirements($entityId): void
    {
        $entityId = (int) $entityId;
        $context = $this->context($entityId);
        if ($context === null) return;
        $optionIds = $this->queryOptionIds();
        $options = $this->exercises->listAnalysisOptions();
        $selectedOptions = [];
        foreach ($options as $option) {
            if (in_array($option['id'], $optionIds, true)) $selectedOptions[] = $option;
        }
        $query = http_build_query(['analyse_options' => $optionIds], '', '&', PHP_QUERY_RFC3986);
        $this->app->render('exercises/requirements', [
            'entity' => $context['entity'],
            'selected_options' => $selectedOptions,
            'requirements' => $this->exercises->listRequiredFinancialData($optionIds),
            'return_url' => 'entities/' . $entityId . '/exercises/create' . ($query === '' ? '' : '?' . $query),
        ]);
    }

    /** @param string|int $entityId */
    public function store($entityId): void
    {
        $entityId = (int) $entityId;
        if ($this->context($entityId) === null) return;
        if (!$this->validCsrf()) { $this->renderForm($entityId, $this->emptyValues(), ['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], false, 419); return; }
        [$values, $errors] = $this->validate($entityId);
        /** @var array{code:string,start_date:string,end_date:string,archived:int} $values */
        $requiredOptionIds = $this->submittedOptionIds();
        if ($errors !== []) { $this->renderForm($entityId, $values, $errors, false, 200, null, $requiredOptionIds); return; }
        try { $this->exercises->create($entityId, $values, $requiredOptionIds); }
        catch (PDOException $exception) { $this->renderForm($entityId, $values, ['code' => 'Ce code est déjà utilisé pour cette entité.'], false, 200, null, $requiredOptionIds); return; }
        $this->app->redirect('/entities/' . $entityId . '/exercises?created=1');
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
        if ($exercise === null) { $this->notFound('L’exercice demandé est introuvable pour cette entité.'); return; }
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
        if ($exercise === null) { $this->notFound('L’exercice demandé est introuvable pour cette entité.'); return; }
        if (!$this->validCsrf()) { $this->renderForm($entityId, $this->formValues($exercise), ['general' => 'Votre session a expiré. Rechargez le formulaire puis réessayez.'], true, 419, $id); return; }
        [$values, $errors] = $this->validate($entityId, $id);
        /** @var array{code:string,start_date:string,end_date:string,archived:int} $values */
        $requiredOptionIds = $this->submittedOptionIds();
        if ($errors !== []) { $this->renderForm($entityId, $values, $errors, true, 200, $id, $requiredOptionIds); return; }
        try { if (!$this->exercises->update($id, $entityId, $values, $requiredOptionIds)) { $this->notFound(); return; } }
        catch (PDOException $exception) { $this->renderForm($entityId, $values, ['code' => 'Ce code est déjà utilisé pour cette entité.'], true, 200, $id, $requiredOptionIds); return; }
        $this->app->redirect('/entities/' . $entityId . '/exercises?updated=1');
    }

    /**
     * @param string|int $entityId
     * @param string|int $id
     */
    public function importForm($entityId, $id): void
    {
        $entityId = (int) $entityId;
        $context = $this->context($entityId);
        if ($context === null) return;
        $exercise = $this->exercises->find((int) $id, $entityId);
        if ($exercise === null) { $this->notFound('L’exercice demandé est introuvable pour cette entité.'); return; }
        $this->renderImportForm($entityId, (int) $id, (string) $context['entity']['name'], (string) $exercise['code'], null);
    }

    /**
     * @param string|int $entityId
     * @param string|int $id
     */
    public function import($entityId, $id): void
    {
        $entityId = (int) $entityId;
        $id = (int) $id;
        $context = $this->context($entityId);
        if ($context === null) return;
        $exercise = $this->exercises->find($id, $entityId);
        if ($exercise === null) { $this->notFound('L’exercice demandé est introuvable pour cette entité.'); return; }
        $entityName = (string) $context['entity']['name'];
        $exerciseCode = (string) $exercise['code'];

        if (!$this->validCsrf()) {
            $this->renderImportForm($entityId, $id, $entityName, $exerciseCode, 'Votre session a expiré. Rechargez le formulaire puis réessayez.', 419);
            return;
        }
        $files = $this->app->request()->getUploadedFiles();
        $file = $files['file'] ?? null;
        if (!$file instanceof UploadedFile || $file->getError() !== UPLOAD_ERR_OK) {
            $this->renderImportForm($entityId, $id, $entityName, $exerciseCode, 'Sélectionnez un fichier CSV ou Excel (.xlsx) valide.');
            return;
        }
        $extension = strtolower((string) pathinfo($file->getClientFilename(), PATHINFO_EXTENSION));
        if ($extension !== 'csv' && $extension !== 'xlsx') {
            $this->renderImportForm($entityId, $id, $entityName, $exerciseCode, 'Le format accepté est CSV ou Excel .xlsx.');
            return;
        }

        try {
            $count = $this->imports->importFile($file->getTempName(), $extension, $id, $entityId);
        } catch (InvalidArgumentException $exception) {
            $this->renderImportForm($entityId, $id, $entityName, $exerciseCode, $exception->getMessage());
            return;
        } catch (PDOException $exception) {
            $this->renderImportForm($entityId, $id, $entityName, $exerciseCode, 'Une erreur est survenue pendant l’enregistrement des données.');
            return;
        }
        $this->app->redirect('/entities/' . $entityId . '/exercises?imported=' . $count);
    }

    /**
     * @param string|int $entityId
     * @param string|int $id
     */
    public function dataForm($entityId, $id): void
    {
        $entityId = (int) $entityId;
        $context = $this->context($entityId);
        if ($context === null) return;
        $exercise = $this->exercises->find((int) $id, $entityId);
        if ($exercise === null) { $this->notFound('L’exercice demandé est introuvable pour cette entité.'); return; }
        $this->renderDataForm($entityId, (int) $id, (string) $context['entity']['name'], (string) $exercise['code'], $this->exercises->listExerciseData((int) $id, $entityId), null);
    }

    /**
     * @param string|int $entityId
     * @param string|int $id
     */
    public function saveData($entityId, $id): void
    {
        $entityId = (int) $entityId;
        $id = (int) $id;
        $context = $this->context($entityId);
        if ($context === null) return;
        $exercise = $this->exercises->find($id, $entityId);
        if ($exercise === null) { $this->notFound('L’exercice demandé est introuvable pour cette entité.'); return; }

        $rows = $this->exercises->listExerciseData($id, $entityId);
        if (!$this->validCsrf()) {
            $this->renderDataForm($entityId, $id, (string) $context['entity']['name'], (string) $exercise['code'], $rows, 'Votre session a expiré. Rechargez la page puis réessayez.', 419);
            return;
        }

        $submitted = $this->app->request()->data->getData()['amounts'] ?? null;
        if (!is_array($submitted)) {
            $this->renderDataForm($entityId, $id, (string) $context['entity']['name'], (string) $exercise['code'], $rows, 'Les montants transmis sont invalides.', 422);
            return;
        }
        $amounts = [];
        foreach ($submitted as $key => $value) {
            if ((!is_string($key) && !is_int($key)) || !ctype_digit((string) $key) || !is_string($value)) {
                $this->renderDataForm($entityId, $id, (string) $context['entity']['name'], (string) $exercise['code'], $rows, 'Les montants transmis sont invalides.', 422);
                return;
            }
            $amounts[(int) $key] = $value;
        }

        try {
            $this->exercises->updateExerciseData($id, $entityId, $amounts);
        } catch (InvalidArgumentException $exception) {
            foreach ($rows as &$row) {
                if (array_key_exists($row['id'], $amounts)) $row['montant'] = $amounts[$row['id']];
            }
            unset($row);
            $this->renderDataForm($entityId, $id, (string) $context['entity']['name'], (string) $exercise['code'], $rows, $exception->getMessage(), 422);
            return;
        } catch (PDOException $exception) {
            $this->renderDataForm($entityId, $id, (string) $context['entity']['name'], (string) $exercise['code'], $rows, 'Une erreur est survenue pendant la sauvegarde des montants.', 500);
            return;
        }
        $this->app->redirect('/entities/' . $entityId . '/exercises?data_saved=1');
    }

    /**
     * @param string|int $entityId
     * @param string|int $id
     */
    public function template($entityId, $id, string $format): void
    {
        $entityId = (int) $entityId;
        $context = $this->context($entityId);
        if ($context === null) return;
        $exercise = $this->exercises->find((int) $id, $entityId);
        if ($exercise === null) { $this->notFound('L’exercice demandé est introuvable pour cette entité.'); return; }

        $rows = $this->templates->rows((int) $id, $entityId);
        if ($format === 'csv') {
            $content = $this->templates->csv($rows);
            $contentType = 'text/csv; charset=UTF-8';
        } elseif ($format === 'xlsx') {
            $content = $this->templates->xlsx($rows);
            $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } else {
            $this->renderNotFound('Le format « ' . $format . ' » est incorrect. Choisissez csv ou xlsx.', 400);
            return;
        }

        $response = $this->app->response();
        $response->header('Content-Type', $contentType);
        $response->header('Content-Disposition', 'attachment; filename="exercice-' . (int) $id . '-rubriques.' . $format . '"');
        $response->header('X-Content-Type-Options', 'nosniff');
        $response->write($content);
    }

    /** @return array<string,mixed>|null */
    /** @return array{entity:array<string,mixed>,user:array<string,mixed>}|null */
    private function context(int $entityId): ?array
    {
        $user = $this->auth->currentUser();
        if ($user === null) { $this->app->redirect('/login'); return null; }
        $entity = $this->entities->findForUser($entityId, (int) $user['id'], (int) $user['organization_id']);
        if ($entity === null) { $this->notFound('L’entité demandée est introuvable ou inaccessible.'); return null; }
        return ['entity' => $entity, 'user' => $user];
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
     * @param array<int,int>|null $selectedOptionIds
     */
    private function renderForm(int $entityId, array $values, array $errors, bool $editing, int $status = 200, ?int $id = null, ?array $selectedOptionIds = null): void
    {
        $this->app->response()->status($status);
        $options = $this->exercises->listAnalysisOptions($editing ? $id : null);
        if ($selectedOptionIds !== null) {
            $selected = array_fill_keys($selectedOptionIds, true);
            foreach ($options as &$option) {
                $option['requis'] = isset($selected[$option['id']]) ? 1 : 0;
            }
            unset($option);
        }
        $this->app->render('exercises/form', ['entity_id' => $entityId, 'exercise_id' => $id, 'values' => $values, 'errors' => $errors, 'editing' => $editing, 'analysis_options' => $options]);
    }

    private function renderImportForm(int $entityId, int $id, string $entityName, string $exerciseCode, ?string $error, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('exercises/import', [
            'entity_id' => $entityId,
            'exercise_id' => $id,
            'entity_name' => $entityName,
            'exercise_code' => $exerciseCode,
            'error' => $error,
        ]);
    }

    /** @param array<int,array{id:int,rubrique_id:int,code:string,libelle:string,montant:string}> $rows */
    private function renderDataForm(int $entityId, int $id, string $entityName, string $exerciseCode, array $rows, ?string $error, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('exercises/data', [
            'entity_id' => $entityId,
            'exercise_id' => $id,
            'entity_name' => $entityName,
            'exercise_code' => $exerciseCode,
            'rows' => $rows,
            'error' => $error,
        ]);
    }

    /** @param array<string,mixed> $entity */
    private function renderExerciseIndex(int $entityId, array $entity, ?string $analysisError = null, int $status = 200): void
    {
        $query = $this->app->request()->query->getData();
        $this->app->response()->status($status);
        $this->app->render('exercises/index', [
            'entity' => $entity,
            'exercises' => $this->exercises->listForEntity($entityId),
            'created' => ($query['created'] ?? null) === '1',
            'updated' => ($query['updated'] ?? null) === '1',
            'imported' => isset($query['imported']) ? max(0, (int) $query['imported']) : null,
            'data_saved' => ($query['data_saved'] ?? null) === '1',
            'analysis_error' => $analysisError,
        ]);
    }

    /** @return array<int,int> */
    private function submittedOptionIds(): array
    {
        $data = $this->app->request()->data->getData();
        $submitted = $data['analyse_options'] ?? [];
        if (!is_array($submitted)) return [];
        $ids = [];
        foreach ($submitted as $value) {
            if ((is_string($value) || is_int($value)) && ctype_digit((string) $value)) $ids[] = (int) $value;
        }
        return array_values(array_unique($ids));
    }

    /** @return array<int,int> */
    private function queryOptionIds(): array
    {
        $query = $this->app->request()->query->getData();
        $submitted = $query['analyse_options'] ?? [];
        if (!is_array($submitted)) return [];
        $ids = [];
        foreach ($submitted as $value) {
            if ((is_string($value) || is_int($value)) && ctype_digit((string) $value)) $ids[] = (int) $value;
        }
        return array_values(array_unique($ids));
    }
    private function post(string $key): string { $value = $this->app->request()->data->{$key} ?? ''; return is_string($value) ? trim($value) : ''; }
    private function validCsrf(): bool { return $this->csrf->isValid($this->post('_csrf')); }
    private function notFound(string $message = 'La ressource demandée est introuvable.'): void
    {
        $this->renderNotFound($message, 404);
    }

    private function renderNotFound(string $message, int $status): void
    {
        $this->app->response()->status($status);
        $this->app->render('entities/not-found', ['message' => $message]);
    }
}
