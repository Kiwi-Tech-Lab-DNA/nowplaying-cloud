# 01 — Scaffold + device auth + `/health`

**Slice goal:** a running Laravel app where `/health` is public, every other route
requires a valid device Bearer token, and there's a command to mint a dev token. The
thinnest authenticated round-trip.

**Depends on:** nothing (first slice).

## Build

- Scaffold a fresh **Laravel (PHP 8.3)** app in this repo (`composer create-project
  laravel/laravel .` into the repo root, preserving `docs/`, `CONTEXT.md`,
  `README.md`). Use **Pest** for tests.
- Install **Sanctum**; publish its migration. Make a **`Device`** model the tenant:
  `id`, `name`, timestamps, `HasApiTokens`.
- **DB:** SQLite for local (`DB_CONNECTION=sqlite`, `database/database.sqlite`).
  Config a `pgsql` path for prod via env (no Postgres needed locally).
- **`config/nowplaying.php`** with the tunables: `freshness_timeout` (`T`, default
  `90`), `idle_after` (`IDLE_AFTER`, default `3`), `recent_max` (`90`), Cloudinary
  cloud name + card/tile transform strings (read later).
- **Artisan command** `php artisan device:create {name}` → creates a `Device`, issues
  a Sanctum token, prints it once. (Phase-1 token bootstrap; no UI.)
- **Routes** (`routes/api.php`): `GET /health` (public) → `{status:"ok",
  min_supported_version:"1.0.0"}`. Group the rest under `auth:sanctum`. Add a
  placeholder `GET /nowplaying` returning `{state:"setup"}` so auth is exercisable.
- Resolve the tenant from the token in the protected routes (`$request->user()` ⇒ the
  `Device`).

## Deep modules + oracle

None this slice.

## Acceptance

```bash
php artisan migrate
TOKEN=$(php artisan device:create bench | tail -1)
php artisan serve &                 # localhost:8000

curl -s localhost:8000/api/health                       # {"status":"ok","min_supported_version":"1.0.0"}
curl -s -o /dev/null -w '%{http_code}\n' localhost:8000/api/nowplaying          # 401
curl -s -o /dev/null -w '%{http_code}\n' -H "Authorization: Bearer bad" localhost:8000/api/nowplaying   # 401
curl -s -H "Authorization: Bearer $TOKEN" localhost:8000/api/nowplaying         # {"state":"setup"} (200)
```

Green when: health is public, an absent/bad token is 401, the seeded token is 200.

## References

- Design doc §1 (stack), §3.5 (`/health`), §4 (config defaults), §6 (`devices`).
- ADR-0002 (why Laravel + Sanctum-on-Device).
