# Maintenance guard suite

Isolated checks for `guard()` of `CitOmni\Http\Service\Maintenance`: which requests an app still answers while maintenance is on. No database.

```
php tests/maintenance-guard/run.php
```

Expected: `7 passed, 0 failed`

The suite loads citomni/kernel and citomni/testing from the directory in `CITOMNI_TEST_VENDOR`, which holds packages as `<vendor>/<name>`: an app's `vendor/`, or a directory with a checkout of each package. Without citomni/kernel, it prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing, it fails.

| File | Role |
|---|---|
| `run.php` | The suite. |
| `server.php` | What the servers run before the Kernel in every request: the class loading, and where the app is mounted and who asks. |

## Cases

R marks a regression check: it fails against the guard as it was before the change it guards.

| | Check |
|---|---|
| | `/_system/health` answers under maintenance. The front page, a page that does not exist, `/_system` itself, `/_systems/health`, `/member/_system/health` and `/_system/health` in a query get the 503 of the guard, with its `Retry-After`. No error is logged. |
| | An address on the allowlist reaches the front page, and another address gets the 503. |
| | `/_system/health` answers for an app at the web root, also with `public/` below it, for an app at `/app`, also behind a proxy that takes `/app` off, and for an app that the server has at `/app` and a proxy publishes at the web root. |
| R | It answers when the public root URL has the path of the app and `SCRIPT_NAME` has not. |
| R | It answers when the request spells the path of the app in another letter case than the public root URL or `SCRIPT_NAME`. |
| R | Percent-escapes and trailing slashes count as the Router reads them: `/%5Fsystem/health` answers, and `/_system/`, which the Router reads as `/_system`, gets the 503. |
| R | `/_SYSTEM/Health` answers with `http.router_case_insensitive`, and only then. |

## Regression proof

- Against `guard()` at `citomni/http` `61485b6`: `3 passed, 4 failed`. It took the directory of `SCRIPT_NAME` off, in the same letter case, and compared the rest as it was sent.
- Each of these faults in `guard()` fails at least one case: an empty public root URL or `http.base_url` in place of `CITOMNI_PUBLIC_ROOT_URL`, a fixed script name, `http.router_case_insensitive` always on or always off, the path as it was sent, `/_system` without its last slash, `/_system/` anywhere in the path, an allowlist that lets nobody or everybody through.

## Notes

- The requests go through the real Kernel and the real Router, in a [`TestApp`](https://github.com/citomni/testing#testapp) on PHP's built-in web server. An endpoint that answers has passed the guard, and the Router has found its route.
- `http.router_case_insensitive` needs an app of its own. Both apps read one flag, which the suite writes with `enable()` before their servers start, because OPcache may keep an earlier one.
- The flag file and its backups are covered by the maintenance suite (`tests/maintenance/run.php`).
