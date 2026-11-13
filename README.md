# zifala/carabdheer-laravel

The Laravel package for [Carabdheer](https://carabdheer.com). It tells Carabdheer what your app is doing: exceptions, slow requests and queries, queued jobs, scheduled tasks, mail, logs, backups, database stats and freshness, attacks, logins, weak config and installed packages. Most events go in small batches after the response. Exceptions go at once. A send gives up after `timeout` seconds (2 by default) and never throws into your app.

Laravel 12 or 13 · PHP 8.3+

## Install

1. In Carabdheer: **apps → connect an app**. Copy the app key (`crb_…`).
2. In your app:

```bash
composer require zifala/carabdheer-laravel
```

3. Add the key to `.env`:

```dotenv
CARABDHEER_KEY=crb_your_app_key
```

4. Run the installer. It publishes the config and sends one test event:

```bash
php artisan carabdheer:install
```

The connect page in Carabdheer turns green when the test event arrives.

Without a key (local, CI, tests) the package does nothing and sends nothing.

## What it sends

| Event          | When                                       | Notes                                                                                                                                                                                                                          |
| -------------- | ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| exception      | Every reported exception                   | Class, message, stack (app frames marked), request method, url and headers (authorization, cookies, api keys and csrf tokens replaced by `[filtered]`), user id, environment, release. Same bug is grouped once in Carabdheer. |
| request        | A sample of requests                       | 10 % by default (`requests.sample_rate`), counted back up in charts. Route, status, duration.                                                                                                                                  |
| slow_query     | Queries over 1 s                           | SQL with `?` placeholders, never the bound values; duration, connection.                                                                                                                                                       |
| job            | Processed, failed, retried                 | Class, queue, attempts, wait, error if failed.                                                                                                                                                                                 |
| scheduled_task | Finished or failed                         | Command or callback name, runtime.                                                                                                                                                                                             |
| mail           | Every sent mail                            | Subject, recipient, mailable class. Delivery, bounces and complaints come from Resend webhooks in Carabdheer.                                                                                                                  |
| log            | Log lines at `warning` and above           | Level, message, and up to 20 context values (objects sent as their type name only). The line Laravel writes for an exception already sent is skipped. Keep secrets out of log context.                                         |
| backup         | `spatie/laravel-backup` success or failure | Backup name and disk. Powers the "backup missed" alert.                                                                                                                                                                        |
| database_stats | Every 5 minutes from your scheduler        | Engine, name, size, connections, max connections (mysql, mariadb, pgsql, sqlite).                                                                                                                                              |
| db_probe       | Every 5 minutes from your scheduler        | Per connection: `select 1` latency (best of 3), last query time, each table's row estimate and newest `created_at` / `updated_at`. Skips `migrations`, `jobs`, `failed_jobs`, `cache*`, `sessions`, `telescope_*`, `pulse_*`. Stops after 5 s. |
| security       | A request that looks like an attack        | See [Security](#security).                                                                                                                                                                                                     |
| auth           | Login, failed login, lockout, password reset, logout | IP, user agent, user id, and a sha256 of the lower-cased email or username tried. Never the email or the password.                                                                                                   |
| posture        | Daily, and once from `carabdheer:install`  | Pass / warn / fail for debug mode, env, app key, https, session cookie flags, CORS, open debug tools, `public/.env`, storage link, password length, trusted proxies, SMTP TLS.                                                 |
| dependencies   | Daily, and within 5 minutes of a lock file change | Name and version from `composer.lock`, and from `pnpm-lock.yaml` or `package-lock.json`. Carabdheer checks them against security advisories.                                                                         |

Request bodies, query bindings, cookie values and session data are never sent. The one exception: when a request field matches an attack rule, up to 200 characters around the match go with the security event, and never for fields named like password, token, secret, card, cvv or iban.

## Security

On by default. `CARABDHEER_SECURITY=false` turns off the request watcher and the auth events. It only reports. It never blocks, never changes a response, and never throws into your app.

A middleware at the front of the global stack reads the query, the body (first 200 values), cookie names, the path, the user agent and uploaded files. It matches them against rules from Carabdheer (`GET /api/v1/rules`, cached 6 hours, last good set kept, built-in set when none). One event per attack category per request.

- `signature`: sqli, xss, traversal, rce, lfi, scanner paths (`/.env`, `/wp-login.php`, `/.git/`…) and scanner user agents (sqlmap, nikto, nuclei…).
- `upload`: a dangerous extension, a double extension like `shell.php.jpg`, PHP or a shebang at the start of the file, or a claimed type that does not match the content.
- `unauthorized_write`: a guest POST / PUT / PATCH / DELETE answered 401, 403, 419 or 405.
- `not_found` (404), `denied` (403), `throttled` (429).
- `dropped`: over 300 security events in a minute in one worker, the rest are counted in one event.

Skip paths with `security.ignore_paths`, for example `['webhooks/*']`.

### Blocking (opt-in)

Off by default: the package only reports. An owner turns it on per app in Carabdheer (app → blocking), with a reason. The package reads the mode with the rules.

- `attacks`: a high signature or a dangerous upload gets `403 Request blocked.` (JSON `{"message": …}` for JSON requests).
- `attacks_and_ips`: also guests coming from ips Carabdheer lists for this app (score 80+ or on FireHOL / Spamhaus). Checked in the `web` and `api` middleware groups, so signed-in users pass.
- Every block is sent as a `security` event with kind `blocked`.
- Fails open: if the rules cannot be fetched, nothing is blocked. Paths in `security.ignore_paths` are never blocked.

## Who changed what

On by default. `CARABDHEER_WATCH=false` turns it off.

- `privilege`: a role or permission given or taken through spatie/laravel-permission. Sends the action, the role or permission name, the user changed, who did it and the ip. The package turns `permission.events_enabled` on. Apps without spatie send none.
- `mass_action`: one request or job created, updated or deleted at least `watch.mass_threshold` (`CARABDHEER_MASS_THRESHOLD`, default 100) records of one model. Only Eloquent model events count: `Model::query()->delete()` and raw queries change rows without them. Leave models out with `watch.ignore_models`.

## Settings

`config/carabdheer.php` (published by the installer):

| Key                    | Default                                                         | What it does                                                                      |
| ---------------------- | --------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| `key`                  | `env('CARABDHEER_KEY')`                                         | The app key. Empty means off.                                                     |
| `url`                  | `env('CARABDHEER_URL', 'https://carabdheer.com/api/v1/ingest')` | Ingest address.                                                                   |
| `timeout`              | `2`                                                             | Seconds before a send gives up. A failed send never throws into your app.         |
| `release`              | `env('APP_RELEASE')`                                            | Git sha or version, shown on errors and as deploy markers. Set it in your deploy. |
| `requests.sample_rate` | `0.1`                                                           | Share of requests to send, `0` to `1`.                                            |
| `slow_query_ms`        | `1000`                                                          | Queries slower than this are sent.                                                |
| `log_level`            | `warning`                                                       | Lowest log level sent.                                                            |
| `security.enabled`     | `env('CARABDHEER_SECURITY', true)`                              | Request watcher and auth events.                                                  |
| `security.ignore_paths` | `[]`                                                           | Paths the watcher skips, `Request::is()` patterns.                                |
| `posture.enabled`      | `env('CARABDHEER_POSTURE', true)`                               | Daily config check.                                                               |
| `dependencies.enabled` | `env('CARABDHEER_DEPENDENCIES', true)`                          | Package list from lock files.                                                     |
| `probe.enabled`        | `env('CARABDHEER_PROBE', true)`                                 | Database probe every 5 minutes.                                                   |
| `probe.connections`    | `env('CARABDHEER_PROBE_CONNECTIONS')`, comma list               | Connections to probe. Empty means the default connection.                         |
| `probe.tables`         | `[]`                                                            | Only these tables. Empty means all, minus the skip list.                          |

A config file published before 1.1 has none of the new keys. They are all on by default; publish again (`--force`) to change them.

## Linking containers to the app

If the app runs in Docker and the server runs the Carabdheer agent, label the container with the app's name so its restarts and logs show on the app page:

```yaml
labels:
    carabdheer.app: shop
```

## Checks need the scheduler

Database stats, db probes, posture, dependencies and the rules refresh run from scheduled callbacks (`carabdheer:database-stats`, `carabdheer:db-probe`, `carabdheer:posture`, `carabdheer:dependencies`, `carabdheer:dependencies-changed`, `carabdheer:rules`), so the app's scheduler must run (`php artisan schedule:work`, or cron with `schedule:run`).

## Testing it

```bash
php artisan carabdheer:install
```

runs again safely and sends a new test event. You can also throw one on purpose:

```php
Route::get('/carabdheer-test', fn () => throw new RuntimeException('Carabdheer test'));
```

## Without Laravel

Anything that can send HTTP can report through the ingest API: see `/docs/api` on your Carabdheer.

## License

Proprietary, © Zifala.
