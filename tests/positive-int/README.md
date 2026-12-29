# Positive int suite

Isolated checks for `CitOmni\Http\Util\PositiveInt::parse()`, which decides which request values are a positive int, such as an id or a page number. No Composer, no database, no environment variables.

```
php tests/positive-int/run.php
```

Expected: `8 passed, 0 failed`

## Cases

- The text that PHP writes for a positive int gives that int: 1 to 2000, every power of two with its neighbors, and the last 2001 ints up to `PHP_INT_MAX`.
- The 2000 numbers after `PHP_INT_MAX` are refused, each written as text without becoming a float. So are the two numbers that start over at 0 and 1 in 64 bits, a number of 400 digits, which `(int)` reads as 0, and one of a million digits.
- Zero and negative numbers are refused.
- A positive number that is written in another way is refused: with a leading zero, a sign, decimals, an exponent, another base or a separator.
- Whitespace and invisible characters are refused before, inside and after the number, among them a newline, NUL, a no-break space, a zero width space and a byte order mark.
- Unicode digits are refused, alone and beside ASCII digits.
- Text that is not a number is refused, also with a number in it, and so is invalid UTF-8.
- A value that is not a string is refused: null, booleans, ints, floats, arrays, a resource and objects, also one whose text is a number.

Every PHP diagnostic fails its case, so `parse()` refuses all of them silently.

## Regression proof

`parse()` is new, so each of these took the place of its body. Together they fail every case.

- `(int)` of a string, and null below 1: Five cases fail. Only the first one and those about zero and about values that are not strings pass.
- The check in `AdminUsersController::parseId()` of citomni/admin before `1b50a97`, which compared the number with `PHP_INT_MAX` as floats: The case about the numbers above `PHP_INT_MAX` fails.
- `FILTER_VALIDATE_INT` without the pattern: The cases about other ways to write a number, whitespace and values that are not strings fail.
- The pattern without its `D` modifier: The whitespace case fails on a newline after the number.
- The pattern with `[0-9]+`: The case about zero fails.
- `\d` and the `u` modifier in the pattern, and `(int)` in place of the filter: The cases about Unicode digits and the numbers above `PHP_INT_MAX` fail.
- At most 18 digits: The first case fails.
