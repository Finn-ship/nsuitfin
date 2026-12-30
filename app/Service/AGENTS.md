# AGENTS — Application services (`App\Service`)

Read the root [AGENTS.md](../../AGENTS.md) and [SECURITY.md](../../SECURITY.md) first.

## Purpose

Application services coordinate domain operations shared across HTTP actions. Keep request parsing and rendering in controllers, and keep SQL access parameterized through `flight\database\SimplePdo`.

## Conventions

- Use namespace `App\Service` and constructor injection for dependencies.
- Services may coordinate database transactions and session state when that operation belongs to the application flow.
- Return only the data an application caller needs; never expose password hashes to controllers or templates.
- Keep tenant identifiers explicit in session/authentication state and in future tenant-scoped data queries.
- Throw or return clear domain outcomes; do not return raw SQL errors to users.
- Do not use Flight facades, HTTP superglobals, or Twig from this layer.

