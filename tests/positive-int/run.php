<?php
declare(strict_types=1);
/*
 * This file is part of the CitOmni framework.
 * Low overhead, high performance, ready for anything.
 *
 * For more information, visit https://github.com/citomni
 *
 * Copyright (c) 2012-present Lars Grove Mortensen
 * SPDX-License-Identifier: MIT
 *
 * For full copyright, trademark, and license information,
 * please see the LICENSE file distributed with this source code.
 */

namespace CitOmni\Http\Tests\PositiveInt;

use CitOmni\Http\Util\PositiveInt;
use function CitOmni\Http\Tests\Support\check;
use function CitOmni\Http\Tests\Support\done;
use function CitOmni\Http\Tests\Support\test;

/*
 * Isolated suite for CitOmni\Http\Util\PositiveInt: which request values are a positive int.
 *
 * Usage:
 *   php tests/positive-int/run.php
 *
 * Notes:
 * - Needs no other package and no environment variable.
 * - The error handler below turns every PHP diagnostic into a failed case, so a refused value is
 *   also one that parse() handles silently.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	if ((\error_reporting() & $errno) === 0) {
		return false;
	}

	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/support/cases.php';


/**
 * Write a number near PHP_INT_MAX as text.
 *
 * Counts in the last four digits only, so a number above PHP_INT_MAX never becomes a float.
 *
 * @param  int  $offset  Distance from PHP_INT_MAX, from -2000 to 2000.
 * @return string
 */
function nearLimit(int $offset): string {
	$limit = (string)\PHP_INT_MAX;

	return \substr($limit, 0, -4) . ((int)\substr($limit, -4) + $offset);
}


/**
 * Fail the current case unless parse() refuses every value.
 *
 * @param  array<mixed>  $values
 * @return void
 * @throws \CitOmni\Http\Tests\Support\CheckFailed  When it gives an int for one of them.
 */
function checkRefused(array $values): void {
	foreach ($values as $value) {
		$int = PositiveInt::parse($value);
		$shown = \is_string($value) ? \substr((string)\json_encode($value, \JSON_INVALID_UTF8_SUBSTITUTE), 0, 60) : \get_debug_type($value);

		check($int === null, $shown . ' gave ' . $int);
	}
}


test('The text that PHP writes for a positive int gives that int, up to PHP_INT_MAX', function (): void {
	$ints = \range(1, 2000);

	for ($bit = 11; $bit < \PHP_INT_SIZE * 8 - 1; $bit++) {
		\array_push($ints, (1 << $bit) - 1, 1 << $bit, (1 << $bit) + 1);
	}

	for ($offset = -2000; $offset <= 0; $offset++) {
		$ints[] = \PHP_INT_MAX + $offset;
	}

	foreach ($ints as $int) {
		check(PositiveInt::parse((string)$int) === $int, $int . ' did not come back');
	}
});

test('Every number above PHP_INT_MAX is refused, from the next one on', function (): void {
	for ($offset = 1; $offset <= 2000; $offset++) {
		checkRefused([nearLimit($offset)]);
	}

	// Counted in 64 bits, the first two start over at 0 and 1.
	checkRefused(['18446744073709551616', '18446744073709551617', '99999999999999999999', \str_repeat('9', 400), \str_repeat('1', 1000000)]);
});

test('Zero and negative numbers are refused', function (): void {
	checkRefused(['0', '00', '-0', '+0', '-1', '-42', '-9223372036854775808']);
});

test('Another way to write a positive number is refused', function (): void {
	checkRefused(['042', '0042', '+42', '42.', '42.0', '42,0', '.42', '42e0', '42E0', '4.2e1', '0x2A', '0b101010', '0o52', '4_2', '4,200', '4.200', "4'200"]);
});

test('Whitespace and invisible characters are refused before, inside and after the number', function (): void {
	$characters = [' ', "\t", "\n", "\r", "\r\n", "\v", "\f", "\0", "\x7F", "\u{85}", "\u{A0}", "\u{2007}", "\u{2009}", "\u{202F}", "\u{3000}", "\u{200B}", "\u{2060}", "\u{FEFF}"];

	foreach ($characters as $character) {
		checkRefused([$character . '42', '4' . $character . '2', '42' . $character, $character]);
	}
});

test('Unicode digits are refused, alone and beside ASCII digits', function (): void {
	// Arabic-Indic, Extended Arabic-Indic, Devanagari, Bengali, Thai, fullwidth and mathematical
	// bold, which are decimal digits, and then superscript, circled and Roman.
	$ones = ["\u{661}", "\u{6F1}", "\u{967}", "\u{9E7}", "\u{E51}", "\u{FF11}", "\u{1D7CF}", "\u{B9}", "\u{2460}", "\u{2160}"];

	foreach ($ones as $one) {
		checkRefused([$one, $one . '2', '2' . $one, '2' . $one . '2']);
	}
});

test('Text that is not a number is refused, also with a number in it', function (): void {
	checkRefused(['', 'abc', '42abc', 'abc42', '4a2', '42;43', '42-43', '42 OR 1=1', "42'", '%34%32', 'true', 'null', 'NAN', 'INF', "\xFF", "42\xFF", "\xC3\x28"]);
});

test('A value that is not a string is refused', function (): void {
	$stringable = new class {
		public function __toString(): string {
			return '42';
		}
	};

	checkRefused([null, true, false, 42, \PHP_INT_MAX, 42.0, 42.5, \NAN, \INF, [], ['42'], ['id' => '42'], new \stdClass(), $stringable, static fn(): string => '42', \STDIN]);
});

done();
