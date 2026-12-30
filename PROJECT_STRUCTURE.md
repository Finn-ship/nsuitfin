# Structure du projet et journal

Ce document est la carte de rÃ©fÃ©rence pour savoir oÃ¹ placer un fichier ou une implÃ©mentation. Les agents qui changent l'architecture doivent tenir Ã  jour la carte et le journal ci-dessous, selon les rÃ¨gles de `AGENTS.md`.

## Carte actuelle

| Besoin | Emplacement | RÃ´le |
|---|---|---|
| EntrÃ©e HTTP et fichiers accessibles publiquement | `public/` | `index.php` dÃ©marre l'application; assets accessibles au navigateur sous `public/assets/`. |
| DÃ©marrage, configuration, services partagÃ©s et routes | `app/config/` | Bootstrap Flight, enregistrement des dÃ©pendances et dÃ©finition des routes. |
| Actions HTTP | `app/Controller/` | ContrÃ´leurs Flight injectÃ©s par le conteneur. |
| Traitement transversal des requÃªtes | `app/Middleware/` | Middleware HTTP, par exemple les en-tÃªtes de sÃ©curitÃ©. |
| OpÃ©rations applicatives rÃ©utilisables | `app/Service/` | Services mÃ©tier qui coordonnent les modÃ¨les, les transactions ou l'Ã©tat de session; consignes dans `app/Service/AGENTS.md`. |
| ModÃ¨les de donnÃ©es applicatifs | `app/Model/` | ModÃ¨les ActiveRecord utilisant SimplePdo. |
| Configuration et services utilitaires | `app/Utils/` | Classes partagÃ©es telles que `Config`, `Env` et `DatabaseFactory`. |
| Pages HTML et fragments | `app/views/` | Templates Twig; pages d'authentification sous `auth/`, espace connectÃ© sous `dashboard/`, gestion des entitÃ©s sous `entities/`, gestion des exercices sous `exercises/`, pages complÃ¨tes Ã©tendues depuis `layout.twig`. |
| Commandes Runway propres au projet | `app/commands/` | Classes de commandes sous le namespace `App\Command`. |
| SchÃ©ma et Ã©volution de base de donnÃ©es | `migrations/` | Fichiers SQL spÃ©cifiques au moteur. `organizations` et `users` portent le tenant et ses comptes; `financial_data_requirements` est le catalogue partagÃ© des postes Ã  saisir; les nouvelles donnÃ©es client doivent Ãªtre rattachÃ©es Ã  `organization_id`. |
| Analyse par exercice | `migrations/` et `app/Service/ExerciseService.php` | `analyse_option` et `analyse_financial_data` definissent le catalogue partage; `exercice_analyse_option` memorise les options requises (0/1) pour chaque exercice. |
| Import, modeles et edition des donnees d exercice | `app/Service/ExerciseImportService.php`, `app/Service/ExerciseTemplateService.php`, `app/Service/ExerciseService.php`, `app/Controller/ExerciseController.php`, `app/views/exercises/import.twig`, `app/views/exercises/data.twig`, `app/views/exercises/index.twig` | Importe CSV/XLSX, genere des modeles selon les analyses requises, puis affiche et met a jour les montants de `exercice_donnee` avec portee exercice et entite. |
| VÃ©rifications automatisÃ©es | `tests/` | Tests PHPUnit, organisÃ©s par type ou composant. |
| Calculs et donnÃ©es financiÃ¨res Python | `services/FinanceToolkit/` | Checkout du dÃ©pÃ´t FinanceToolkit. Garder ses dÃ©pendances Python dans son `.venv` local; ne pas y placer le code PHP de l'application. |
| Styles du navigateur | `public/assets/css/` | CSS partagÃ© avec des classes BEM; les templates ne contiennent pas de styles inline. |
| Scripts du navigateur | `public/assets/js/` | JavaScript externe pour les interactions client, sans script inline dans Twig. `bulk-selection.js` fournit la sélection multiligne réutilisable, activée par attributs `data-*` sur les vues concernées. |
| DÃ©pendances PHP installÃ©es | `vendor/` | GÃ©nÃ©rÃ© par Composer; ne pas modifier directement. |
| Cache et journaux d'exÃ©cution | `app/cache/`, `app/log/` | Fichiers gÃ©nÃ©rÃ©s par l'application; ne pas y placer de code source. |
| Consignes pour les agents | `AGENTS.md` et fichiers `AGENTS.md` locaux | Conventions gÃ©nÃ©rales et consignes propres Ã  chaque couche. |

### RÃ¨gles de placement

- Ajouter une route dans `app/config/routes.php`, puis son action dans le contrÃ´leur concernÃ©.
- Mettre les rÃ¨gles mÃ©tier dans un service ou un modÃ¨le adaptÃ©, pas dans un template Twig.
- Ajouter une dÃ©pendance partagÃ©e dans Composer et son cÃ¢blage dans `app/config/services.php`.
- Ajouter les modÃ¨les de domaine sous `app/Model/` quand une entitÃ© a besoin d'un modÃ¨le ActiveRecord, et toujours crÃ©er son schÃ©ma sous `migrations/`. Les opÃ©rations transactionnelles d'authentification peuvent utiliser SimplePdo dans `app/Service/AuthService.php`.
- Mettre les opÃ©rations d'authentification et de gestion de session dans `app/Service/AuthService.php`; laisser le traitement des formulaires dans `app/Controller/AuthController.php`.
- Les comptes utilisent l'identifiant de tenant de `organizations`; chaque nouvelle table de donnÃ©es client doit Ãªtre reliÃ©e Ã  un tenant et chaque requÃªte doit appliquer cette portÃ©e.
- Les entitÃ©s appartiennent Ã  un utilisateur et Ã  son organisation; lire et modifier dans `app/Service/EntityService.php`, avec les deux identifiants appliquÃ©s par le serveur.
- Garder les secrets dans `.env`; ne pas versionner `.env` ni `app/config/config.php`.
- Pour l'interface, suivre les rÃ¨gles UI et BEM dans `AGENTS.md`; utiliser Twig dans `app/views/` et les assets destinÃ©s au navigateur sous `public/assets/`.
- FinanceToolkit est un dÃ©pÃ´t Python sÃ©parÃ©. Une future communication entre PHP et Python doit avoir une frontiÃ¨re explicite documentÃ©e ici avant d'ajouter les adaptateurs ou endpoints correspondants.

## Journal des changements structurels

### 2026-12-29 â€” Initialisation de la carte

- Document des emplacements de code ajoutÃ© Ã  la racine du projet.
- L'application web Flight reste organisÃ©e sous `app/`, avec `public/` comme racine HTTP.
- FinanceToolkit reste isolÃ© sous `services/FinanceToolkit/`; aucune API de liaison PHP/Python n'est encore dÃ©finie.

### 2026-12-29 â€” Authentification et premier tenant

- Ajout de `app/Service/` pour les opÃ©rations applicatives partagÃ©es, notamment `AuthService` et `CsrfToken`.
- Ajout des routes `/register`, `/login`, `/logout` (POST) et `/dashboard`, des vues correspondantes et de la feuille `public/assets/css/app.css`.
- Ajout des tables `organizations` et `users` avec migrations SQLite et MySQL; l'inscription crÃ©e une organisation et son premier compte propriÃ©taire.
- Toute future donnÃ©e client doit Ãªtre liÃ©e Ã  `organization_id` et filtrÃ©e sur ce tenant cÃ´tÃ© serveur.

### ModÃ¨le d'entrÃ©e

Pour une modification structurelle future, ajouter une entrÃ©e datÃ©e dÃ©crivant les rÃ©pertoires ou responsabilitÃ©s touchÃ©s et l'emplacement Ã  utiliser pour les prochains changements.

### 2026-12-29 - Parametres du compte utilisateur

- Ajout de `/settings` et des actions POST de modification du nom de profil et du mot de passe.
- La logique du compte vit dans `app/Service/AccountSettingsService.php`; le hachage est partage via `app/Service/PasswordHasher.php`.
- La page est `app/views/settings/account.twig`. Les parametres metier sont indiques comme a venir; aucun parcours de reinitialisation du mot de passe nest inclus.

### 2026-12-29 - Entites utilisateur

- Ajout de la table `entities` avec migrations SQLite et MySQL, liee a `users` et `organizations`.
- Les actions HTTP se trouvent dans `app/Controller/EntityController.php`; `app/Service/EntityService.php` applique systematiquement le proprietaire et le tenant aux lectures et mises a jour.
- Les pages de liste et de formulaire se trouvent sous `app/views/entities/`; la devise MGA est proposee par defaut.

### 2026-12-30 - Catalogue des postes financiers requis

- Ajout de `financial_data_requirements`, un catalogue partage sans donnees client, initialise par migration SQLite et MySQL avec les 27 codes B1-B14, R1-R9 et F1-F4.
- Les valeurs `libelle_moteur` reprennent les libelles generiques des fichiers `services/FinanceToolkit/financetoolkit/normalization/{balance,income,cash}.csv`; les nouveaux postes doivent conserver ces libelles canoniques pour rester compatibles avec le moteur.

### 2026-12-30 - Exercices par entite

- Ajout de la table exercises, rattachee a entities sans rattachement direct au tenant; son acces est protege par le controle proprietaire + organisation de l'entite.
- Les pages de creation et de modification se trouvent sous app/views/exercises/; les migrations SQLite et MySQL imposent un code unique par entite.
- La table `exercice_analyse_option` relie chaque exercice aux options du catalogue; le formulaire et `ExerciseService` enregistrent une ligne par option et synchronisent `requis` lors de la creation ou modification.

### 2026-12-30 - Rubriques requises pour les analyses

- Le formulaire de creation d exercice charge `public/assets/js/exercise-form.js` pour ouvrir la page `app/views/exercises/requirements.twig` avec les options cochees.
- `ExerciseController` autorise la page via l entite, et `ExerciseService` fournit les rubriques financieres distinctes liees aux options selectionnees.
- Les prochains scripts navigateur vont dans `public/assets/js/`; les vues de consultation des rubriques restent sous `app/views/exercises/`.

### 2026-12-30 - Import des donnees par exercice

- Chaque ligne d exercice propose une page d import authentifiee; les fichiers CSV et XLSX sont lus par `ExerciseImportService` sans conserver les fichiers dans le webroot.
- `exercice_donnee` stocke une valeur par exercice et rubrique; les importations ulterieures mettent a jour les rubriques deja presentes et ajoutent les nouvelles.
- Le formulaire et les controles de l import restent sous `app/views/exercises/` et `app/Service/`; le schema SQLite/MySQL est defini dans les migrations appairees.

### 2026-12-30 - Modeles de saisie par exercice

- ExerciseTemplateService genere des fichiers CSV et XLSX a telecharger depuis chaque ligne d exercice; les rubriques viennent des options requises via `analyse_financial_data`.
- Les modeles pre-remplissent le code rubrique, son libelle, le nom de l entite et le code exercice, avec la colonne montant vide; aucun schema supplementaire n est necessaire.

### 2026-12-30 - Modification des donnees d exercice

- La page pp/views/exercises/data.twig permet de consulter et modifier les montants importes pour un exercice; ExerciseService applique la portee exercice et entite et sauvegarde les changements en transaction.
- Les routes GET et POST des donnees et le lien depuis la liste des exercices restent dans les emplacements existants du module exercices.

### 2026-12-30 - Selection multiligne reutilisable

- Les interactions de selection multiligne sont implementes dans `public/assets/js/bulk-selection.js`; les styles BEM reutilisables correspondants sont dans `public/assets/css/app.css` sous le bloc `bulk-selection`.
- Une vue active la fonctionnalite en chargeant ce script et en fournissant les attributs `data-bulk-selection`, `data-selection-table`, `data-selection-item` et les controles associes; la premiere activation est `app/views/exercises/index.twig`.
- Le script et les classes ne sont pas lies au module exercices; pour une autre liste tabulaire, reutiliser les attributs et classes existants plutot que creer des variantes nommees pour la page.
