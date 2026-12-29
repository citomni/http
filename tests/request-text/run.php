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

namespace CitOmni\Http\Tests\RequestText;

use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;
use function CitOmni\Http\Tests\Support\check;
use function CitOmni\Http\Tests\Support\done;
use function CitOmni\Http\Tests\Support\failWithout;
use function CitOmni\Http\Tests\Support\skipWithout;
use function CitOmni\Http\Tests\Support\test;

/*
 * Isolated suite for getString() and postString() of the request service: that they return a text
 * as it was sent, and null for everything else.
 *
 * Usage:
 *   php tests/request-text/run.php
 *
 * Notes:
 * - Needs citomni/kernel and citomni/testing in CITOMNI_TEST_VENDOR. It is skipped without the
 *   first and fails without the second.
 * - parse_str() fills $_GET and $_POST, because it parses a string as PHP parses the query string
 *   of a request.
 * - The error handler below turns every PHP diagnostic into a failed case, so a value that gives
 *   null also gives no warning.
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

skipWithout('citomni/kernel');
failWithout('citomni/testing');

$request = (new TestApp(TempDir::create('http_request_text') . '/app', []))->app()->request;


test('A text comes back as it was sent, whatever is in it', function () use ($request): void {
	$texts = ['', '0', ' ', "  two  words \t\r\n", '<b title="x">&amp; \'y\'</b>', '1e3', 'Array', 'null', '[]', '%20+', "Bl\u{E5}b\u{E6}r", "e\u{301}", "\u{FEFF}\u{200B}", "a\0b", "\xFF\xC3", \str_repeat('x', 100000)];

	foreach ($texts as $text) {
		\parse_str('field=' . \rawurlencode($text), $_GET);
		\parse_str('field=' . \rawurlencode($text), $_POST);
		$shown = \substr((string)\json_encode($text, \JSON_INVALID_UTF8_SUBSTITUTE), 0, 60);

		check($request->getString('field') === $text, 'getString() changed ' . $shown);
		check($request->postString('field') === $text, 'postString() changed ' . $shown);
	}
});

test('getString() reads the query alone, postString() the form body alone, and a missing field gives null', function () use ($request): void {
	\parse_str('both=from+the+query&query=q', $_GET);
	\parse_str('both=from+the+body&body=b', $_POST);

	check($request->getString('both') === 'from the query', 'getString() did not read the query');
	check($request->postString('both') === 'from the body', 'postString() did not read the form body');
	check($request->getString('body') === null, 'getString() found a field of the form body');
	check($request->postString('query') === null, 'postString() found a query parameter');
	check($request->getString('missing') === null, 'getString() found a missing parameter');
	check($request->postString('missing') === null, 'postString() found a missing field');
});

test('A field sent as a list gives null, like a missing one, while get() and post() give the list', function () use ($request): void {
	$lists = [
		'field[]=x'           => ['x'],
		'field[]='            => [''],
		'field[]=x&field[]=y' => ['x', 'y'],
		'field[name]=x'       => ['name' => 'x'],
		'field[][]=x'         => [['x']],
		'field=x&field[]=y'   => ['y'],
		'field%5B%5D=x'       => ['x'],
	];

	foreach ($lists as $sent => $list) {
		\parse_str($sent, $_GET);
		\parse_str($sent, $_POST);

		check($request->get('field') === $list && $request->post('field') === $list, $sent . ': get() or post() did not give the list');
		check($request->getString('field') === null, $sent . ': getString() gave ' . \json_encode($request->getString('field')));
		check($request->postString('field') === null, $sent . ': postString() gave ' . \json_encode($request->postString('field')));
	}
});

test('A value that is not a string gives null and is not converted', function () use ($request): void {
	$stringable = new class {
		public function __toString(): string {
			return 'text';
		}
	};

	// PHP fills $_GET and $_POST with strings and arrays only, but code can put anything there.
	foreach ([null, true, false, 0, 42, 4.2, [], $stringable] as $value) {
		$_GET = $_POST = ['field' => $value];

		check($request->getString('field') === null, 'getString() took ' . \get_debug_type($value));
		check($request->postString('field') === null, 'postString() took ' . \get_debug_type($value));
	}
});

done();
