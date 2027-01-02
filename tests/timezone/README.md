# Timezone suite

Isolated checks for the timezones of a served app. PHP is in UTC after boot, the system endpoints tell both timezones, and what a visitor reads on the maintenance page and on the error page is in local time, while the error log is in UTC. No database.

```
php tests/timezone/run.php
```

Expected: `4 passed, 0 failed`

The suite loads citomni/kernel and citomni/testing from the directory in `CITOMNI_TEST_VENDOR`, which holds packages as `<vendor>/<name>`: an app's `vendor/`, or a directory with a checkout of each package. Without citomni/kernel, it prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing, it fails.

## Cases

R marks a regression check: it fails against `citomni/http` `935c24e` with the kernel that the package requires.

| | Check |
|---|---|
| R | `/_system/time` and `/_system/health` tell `UTC` as the timezone of PHP and `Europe/Copenhagen` as that of the app. `time_utc` and `time_local` are the same moment, and `server_time_utc` is in UTC. |
| R | The maintenance page shows when the site is back, which is the current local time plus the `Retry-After` of the flag. |
| R | The error page of a missing page shows the current local time with the name of its timezone, such as `CET`. The record in `http_router_404.jsonl` has the time in UTC. |
| R | An app whose `locale.timezone` names no timezone fails at boot, and its error page shows the time in UTC. The error log names the invalid timezone. |

## Regression proof

Against `935c24e`: `0 passed, 4 failed`. Its maintenance page and its error page took the timezone of PHP for that of the app, so the site was back an hour too early in the winter.

## Notes

- The requests go through the real Kernel, in a [`TestApp`](https://github.com/citomni/testing#testapp) on PHP's built-in web server.
- The servers have `date.timezone` at `Asia/Kathmandu`, as `php.ini` can have any timezone, so a case cannot pass because PHP was in UTC or in the timezone of the app already.
- The case about the maintenance page has an app of its own, because OPcache may keep the flag of an app that a server has read.
- How the datetime service and the template helpers show a stored time is covered by the [datetime suite](../datetime/README.md).
