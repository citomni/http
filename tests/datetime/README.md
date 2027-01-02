# Datetime suite

Isolated checks for `CitOmni\Http\Service\Datetime` and the template helpers `$dt()` and `$dtLocal()`: in which timezone a moment is read and shown, and a local time that is shown as it was typed. No database.

```
php tests/datetime/run.php
```

Expected: `13 passed, 0 failed`

The suite loads citomni/kernel and citomni/testing from the directory in `CITOMNI_TEST_VENDOR`, which holds packages as `<vendor>/<name>`: an app's `vendor/`, or a directory with a checkout of each package. Without citomni/kernel, it prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing, it fails.

## Cases

R marks a regression check: it fails against the service at `citomni/http` `935c24e`, which read a string without a timezone in the app's timezone and had no `formatLocal()`.

| | Check |
|---|---|
| R | A string with a date and a time of day, but no timezone, is a moment in UTC: with and without seconds, with a fraction of a second, with a `T`, as `24-12-2026 07:00`, at midnight, with the name of a weekday, in winter, in summer and at New Year. It is shown in the app's timezone. |
| R | Both moments of an hour that comes twice are shown with that hour, each with its own offset, and so are the seconds beside the hour. |
| R | The moments beside an hour that is skipped are shown an hour apart. |
| | A date stays on its day in an app whose timezone is 11 hours behind UTC, 14 hours ahead of it, and between them, in four forms of the date. One has the name of a weekday, for which `date_parse()` gives an hour. |
| R | A date stays on its day also in a timezone that the call names. |
| R | A date is shown as it is also where the day was skipped, as 30 December 2011 in Samoa and 21 August 1993 on Kwajalein, and where its midnight was, as 6 September 2026 in Chile. |
| | A time of day without a date is read in the app's timezone, also when the call names another one to show it in. |
| | A string that names its timezone and an object are shown in their own timezone, an int and null in the app's. An offset in a string throws `\IntlException`, and a text that is no time throws `\DateMalformedStringException`. |
| R | A timezone that the call names shows the same moment there. |
| R | The options of the service win over cfg, an empty or missing value counts as none, and the last resort is UTC and `en_US`. |
| R | `formatLocal()` shows a local time as it was typed, in both halves of the year, in the skipped hour and in the hour that comes twice, in the default locale and in a given one. |
| R | `formatLocal()` refuses an empty text and one that is no time. |
| R | `$dt()` shows a moment in local time and a date on its day, and `$dtLocal()` a local time as typed, in a rendered template. |

## Regression proof

Against `935c24e`: `3 passed, 10 failed`.

## Notes

- The suite runs on the real `App`, in a [`TestApp`](https://github.com/citomni/testing#testapp) in `Europe/Copenhagen` with the locale `da_DK`, and takes the datetime service from the service map.
- PHP is in `Asia/Kathmandu`, which is neither UTC nor the timezone of an app here, so a case cannot pass because the service took PHP's timezone.
