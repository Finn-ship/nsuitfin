# Nsuitfin

Socle d'une application web d'analyse financière construit avec Flight PHP. Le dépôt [FinanceToolkit](https://github.com/JerBouma/FinanceToolkit) est conservé dans `services/FinanceToolkit` et installé dans un environnement Python isolé.

## Prérequis

- PHP 8.2 ou plus récent, avec `pdo_sqlite`, `json` et `zip`
- Composer
- Python 3.11 à 3.15

## Démarrage local

```powershell
composer start
```

Ouvrir ensuite <http://localhost:8000>. La configuration locale est dans `.env`; les valeurs par défaut versionnées sont dans `app/config/config_sample.php`.

## Architecture

```text
public/                   Entrée HTTP et fichiers statiques
app/config/               Bootstrap, routes, services et configuration
app/Controller/           Contrôleurs Flight
app/Middleware/           Middleware HTTP
app/Model/                Modèles de données
app/Service/              Opérations applicatives et authentification
app/Utils/                Configuration et utilitaires partagés
app/views/                Vues Twig
migrations/               Migrations SQLite/MySQL
tests/                    Tests PHPUnit
services/FinanceToolkit/  Dépôt Python FinanceToolkit et son venv local
```

La carte détaillée des emplacements et le journal des changements structurels se trouvent dans [PROJECT_STRUCTURE.md](PROJECT_STRUCTURE.md). Les agents doivent le mettre à jour lorsqu'ils font évoluer l'architecture.

Flight gère l'interface web, le routage, les vues et l'accès aux données applicatives. FinanceToolkit fournit les calculs et l'accès aux données financières côté Python. Le dépôt est en place et ses dépendances de base sont installées dans `services/FinanceToolkit/.venv`; aucune clé de fournisseur de données n'est incluse. Le contrat entre l'application PHP et ce service pourra être défini quand les premiers cas d'usage seront choisis.

## Commandes utiles

```powershell
composer start
php runway --help
php runway migrate
```

Après la migration, l'inscription se fait sur `/register` et la connexion sur `/login`. L'inscription crée un espace entreprise et son premier compte propriétaire, sans confirmation par courriel. La déconnexion est une action POST protégée contre les requêtes CSRF.

Lancer l'environnement Python déjà créé :

```powershell
services\FinanceToolkit\.venv\Scripts\python.exe -c "from financetoolkit import Toolkit; print('FinanceToolkit prêt')"
```

Flight suit le squelette officiel `flightphp/skeleton`. Lire `AGENTS.md` et les consignes locales `app/**/AGENTS.md` avant d'étendre chaque couche. Les clés API et mots de passe doivent rester dans `.env` et ne pas être commités.
