# Request text suite

Isolated checks for `getString()` and `postString()` of `CitOmni\Http\Service\Request`, which return a query parameter or a form field as the text that was sent, and null for everything else. No database.

```
php tests/request-text/run.php
```

Expected: `4 passed, 0 failed`

The suite loads citomni/kernel and citomni/testing from the directory in `CITOMNI_TEST_VENDOR`, which holds packages as `<vendor>/<name>`: an app's `vendor/`, or a directory with a checkout of each package. Without citomni/kernel, it prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing, it fails.

## Cases

- A text comes back as it was sent: empty, only whitespace, with whitespace around it, one that looks like another value, such as `0`, `null` or `Array`, HTML, percent signs, letters outside ASCII, invisible characters, NUL, invalid UTF-8 and 100000 characters.
- `getString()` reads the query alone and `postString()` the form body alone, also when both have the field. A missing field gives null.
- A field sent as a list gives null, like a missing one: one entry, an empty entry, several entries, a named entry, a list in a list, a list after a text, and encoded brackets. `get()` and `post()` give the list.
- A value that is not a string gives null and is not converted: null, booleans, ints, floats, an empty array and an object with a text.

Every PHP diagnostic fails its case, so the methods give null without a warning.

## Regression proof

The methods are new, so each of these took the place of their bodies, first in both and then in `postString()` alone, with the same result. Together they fail every case.

- `(string)($_GET[$key] ?? '')`, the cast that the README of the package showed before: Only the first case passes. The one about lists fails on the warning "Array to string conversion".
- `(string)` of a value that is set, and null otherwise: The cases about lists and about values that are not strings fail.
- `\trim()`, `sanitize()`, or null for an empty text: The first case fails.
- The first entry of a list: The case about lists fails.
- `\is_scalar()` and a cast in place of `\is_string()`: The case about values that are not strings fails.
- The other superglobal, alone or when the field is missing in the right one: The case about the two sources fails.

## Notes

- The suite runs on the real `App`, in a [`TestApp`](https://github.com/citomni/testing#testapp), and gets the request service from the service map.
- `parse_str()` fills `$_GET` and `$_POST`, because it parses a string as PHP parses the query string of a request.
