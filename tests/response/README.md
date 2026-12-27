# Response suite

Isolated checks for `CitOmni\Http\Service\Response`: what reaches the client from `download()`, and after `discardOutput()`, when the request has printed something first. PHP cannot remove every output buffer: An extension can start one without `PHP_OUTPUT_HANDLER_REMOVABLE`, and that of `zlib.output_compression` stays once it has started to compress. No database.

```
php tests/response/run.php
```

Expected: `5 passed, 0 failed`

The suite loads citomni/kernel and citomni/testing from the directory in `CITOMNI_TEST_VENDOR`, which holds packages as `<vendor>/<name>`: an app's `vendor/`, or a directory with a checkout of each package. Without citomni/kernel, it prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing, it fails.

| File | Role |
|---|---|
| `run.php` | The suite. |
| `server.php` | What the server runs before the Kernel in every request: the class loading, and the output buffers that the request asks for. |
| `app/` | The routes of the served app. |
| `../support/OutputController.php` | The actions. Each prints something before it calls the response service. |

## Cases

R marks a regression check: it fails against the response service as it was before the change it guards.

| | Check | Guards |
|---|---|---|
| | `download()` sends the file alone, under both names of `Content-Disposition`, also behind an ordinary buffer with text in it. | Existing behavior |
| | `discardOutput()` removes every buffer that PHP can remove. | The method is new. |
| R | `download()` sends the whole file through a buffer that PHP cannot remove, whatever else PHP can do with it, also with an ordinary buffer below, and logs nothing. | The loop around `ob_end_clean()` never ended. Each round logged a notice, which rotated the log of PHP errors away, until the time limit ended the request. |
| R | A buffer that stays is emptied when PHP allows it. | Same as above. |
| R | `download()` answers 500, without the file and its headers, when text is left in a buffer that stays or below it, and the log names that buffer. | The text came before the file, with status 200 and a `Content-Length` that cut off the end of the file. |

## Regression proof

- Against `Response` at `citomni/http` `6282a97`, before `discardOutput()`: `1 passed, 4 failed`.
- Against `Response` at `citomni/http` `6d75671`, where `discardOutput()` did not fail: `4 passed, 1 failed`. The last check gets status 200.
- Without the `ob_clean()` of `discardOutput()`, the check of the emptied buffer fails.

## Notes

- The suite runs the app through the real Kernel, in a [`TestApp`](https://github.com/citomni/testing#testapp) on PHP's built-in web server. The buffers start before `Kernel::run()`, so the Kernel's own buffer lies on top of them, as in an app.
- The server runs with `output_buffering`, `output_handler` and `zlib.output_compression` off, so the totals are the same whatever php.ini says. A case that needs a buffer below another one asks for it.
- `max_execution_time` is 5 seconds, so a request that goes on forever fails its case instead of holding the suite.
- The file has every byte value and is larger than one chunk of a PHP stream.
