# Release Notes

## Unreleased

## v1.3.0 - 2026-11-13

### Added

- Opt-in blocking, set per app in Carabdheer (app → blocking). `attacks`: high signatures and dangerous uploads get `403 Request blocked.` `attacks_and_ips`: also guests from ips Carabdheer lists for the app (web and api groups; signed-in users pass). Each block is a `security` event with kind `blocked`.
- Fails open: when Carabdheer cannot be reached, nothing is blocked.

## v1.2.0 - 2026-11-13

### Added

- `privilege` events when spatie/laravel-permission gives or takes a role or permission: action, role or permission name, the user changed, who did it, ip. The package turns `permission.events_enabled` on.
- `mass_action` events when one request or job creates, updates or deletes at least `watch.mass_threshold` (100) records of one model through Eloquent.
- Config `watch.enabled`, `watch.mass_threshold`, `watch.ignore_models`; env `CARABDHEER_WATCH`, `CARABDHEER_MASS_THRESHOLD`.

## v1.1.0 - 2026-11-13

### Added

- Security watcher: a global middleware reports attack signatures (sqli, xss, traversal, rce, lfi, scanners), dangerous uploads, guest writes answered 401 / 403 / 419 / 405, 404s, 403s and 429s as `security` events. Report only. Capped at 300 a minute per worker, the rest sent as one `dropped` event with a count.
- Rules from `GET /api/v1/rules` with ETag, cached 6 hours, last good set kept, built-in set as fallback.
- `auth` events for login, failed login, lockout, password reset and logout. Identifiers sent only as sha256.
- `posture` event: 15 config checks, daily and from `carabdheer:install`.
- `dependencies` events from `composer.lock`, `package-lock.json` and `pnpm-lock.yaml`, daily and on lock file change.
- `db_probe` event every 5 minutes: latency, last query time, table row estimates, newest `created_at` / `updated_at`.
- Config: `security.*`, `posture.enabled`, `dependencies.enabled`, `probe.*`, and the `CARABDHEER_SECURITY`, `CARABDHEER_POSTURE`, `CARABDHEER_DEPENDENCIES`, `CARABDHEER_PROBE`, `CARABDHEER_PROBE_CONNECTIONS` env vars.
