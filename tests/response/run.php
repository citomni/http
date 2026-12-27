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

namespace CitOmni\Http\Tests\Response;

use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;
use function CitOmni\Http\Tests\Support\check;
use function CitOmni\Http\Tests\Support\done;
use function CitOmni\Http\Tests\Support\failWithout;
use function CitOmni\Http\Tests\Support\skipWithout;
use function CitOmni\Http\Tests\Support\test;

/*
 * Isolated suite for the response service: what reaches the client from download() and after
 * discardOutput(), when the request has printed something first, also into an output buffer that PHP
 * cannot remove.
 *
 * Usage:
 *   php tests/response/run.php
 *
 * Notes:
 * - Needs citomni/kernel and citomni/testing in CITOMNI_TEST_VENDOR. It is skipped without the
 *   first and fails without the second.
 * - The requests go through the real Kernel in PHP's built-in web server, which starts no buffer of
 *   its own, whatever php.ini says. server.php starts those that a request asks for.
 * - max_execution_time ends a request that goes on forever, so that its case fails and the suite
 *   does not hang.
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


/** What a request can print before the app runs. */
const PRINTED = 'Printed before the app.';

/** Flags of the buffers that PHP cannot remove, by what it can do with them. */
const KEPT_BUFFERS = [
	'nothing'         => 0,
	'empty'           => \PHP_OUTPUT_HANDLER_CLEANABLE,
	'flush'           => \PHP_OUTPUT_HANDLER_FLUSHABLE,
	'empty and flush' => \PHP_OUTPUT_HANDLER_CLEANABLE | \PHP_OUTPUT_HANDLER_FLUSHABLE,
];

$app = new TestApp(TempDir::create('http_response') . '/app', [], files: __DIR__ . '/app');

// Every byte value, in a file larger than one chunk of a PHP stream.
$file = \str_repeat(\implode('', \array_map(\chr(...), \range(0, 255))), 1200);
\file_put_contents($app->root . '/var/report.bin', $file);

// The web server takes output_buffering from php.ini, unlike PHP on the command line. On Windows,
// max_execution_time counts all time that passes, so it has room for a slow machine.
$server = $app->serve(__DIR__ . '/server.php', [
	'output_buffering'        => '0',
	'output_handler'          => '',
	'zlib.output_compression' => '0',
	'max_execution_time'      => '5',
]);


/**
 * Fail the current case unless a response is the file of the app as a download, and nothing else.
 *
 * @param  array{status:int,headers:array<string,string>,body:string}  $response  From HttpServer::request().
 * @param  string  $file  Content of the file.
 * @param  string  $what  What was requested, for the report.
 * @return void
 * @throws \CitOmni\Http\Tests\Support\CheckFailed  When anything differs.
 */
function checkDownload(array $response, string $file, string $what): void {
	check($response['status'] === 200, $what . ': Status ' . $response['status']);
	check($response['body'] === $file, $what . ': Not the file, but ' . \strlen($response['body']) . ' bytes that start with ' . \json_encode(\substr($response['body'], 0, 40), \JSON_INVALID_UTF8_SUBSTITUTE));
	check(($length = $response['headers']['content-length'] ?? '') === (string)\strlen($file), $what . ': Content-Length is "' . $length . '"');
}


// -- 1. Buffers that PHP can remove -------------------------------

test('download() sends the file alone, under both names, and nothing that was printed', function () use ($server, $file): void {
	$response = $server->request('GET', '/report.bin');

	checkDownload($response, $file, 'Without a buffer before the app');
	check(($name = $response['headers']['content-disposition'] ?? '') === 'attachment; filename="__rsrapport_2026.bin"; filename*=UTF-8\'\'%C3%85rsrapport%202026.bin', 'Content-Disposition is ' . $name);

	checkDownload($server->request('GET', '/report.bin', ['X-Test-Below' => PRINTED]), $file, 'With an ordinary buffer before the app');
});

test('discardOutput() removes every buffer, with what was printed into it', function () use ($server): void {
	$response = $server->request('GET', '/buffers.txt', ['X-Test-Below' => PRINTED, 'X-Test-Buffer' => (string)\PHP_OUTPUT_HANDLER_STDFLAGS, 'X-Test-Printed' => PRINTED]);

	check($response['status'] === 200, 'Status ' . $response['status']);
	check($response['body'] === '0', 'The body is ' . \json_encode($response['body']));
});


// -- 2. Buffers that PHP cannot remove ----------------------------

test('download() sends the whole file through a buffer that PHP cannot remove, and logs nothing', function () use ($app, $server, $file): void {
	foreach (KEPT_BUFFERS as $can => $flags) {
		checkDownload($server->request('GET', '/report.bin', ['X-Test-Buffer' => (string)$flags]), $file, 'With a buffer that PHP can ' . $can);
		checkDownload($server->request('GET', '/report.bin', ['X-Test-Below' => '', 'X-Test-Buffer' => (string)$flags]), $file, 'With an ordinary buffer below one that PHP can ' . $can);
	}

	check(($errors = $app->errors()) === [], \count($errors) . ' errors were logged, such as ' . \json_encode($errors[0] ?? ''));
});

test('A buffer that stays is emptied when PHP allows it', function () use ($server, $file): void {
	foreach (['empty', 'empty and flush'] as $can) {
		checkDownload($server->request('GET', '/report.bin', ['X-Test-Buffer' => (string)KEPT_BUFFERS[$can], 'X-Test-Printed' => PRINTED]), $file, 'With text in a buffer that PHP can ' . $can);
	}
});

test('download() fails instead of sending the file after output that PHP cannot discard', function () use ($app, $server, $file): void {
	$requests = [
		'With text in a buffer that PHP can do nothing with' => ['X-Test-Buffer' => (string)KEPT_BUFFERS['nothing'], 'X-Test-Printed' => PRINTED],
		'With text in a buffer that PHP can only flush'      => ['X-Test-Buffer' => (string)KEPT_BUFFERS['flush'], 'X-Test-Printed' => PRINTED],
		'With text below a buffer that PHP can only empty'   => ['X-Test-Below' => PRINTED, 'X-Test-Buffer' => (string)KEPT_BUFFERS['empty']],
	];

	$app->errors(); // Takes what an earlier case has logged.

	foreach ($requests as $what => $headers) {
		$response = $server->request('GET', '/report.bin', $headers);

		check($response['status'] === 500, $what . ': Status ' . $response['status']);
		check(!\str_contains($response['body'], \substr($file, 0, 256)), $what . ': The file was sent');
		check(!isset($response['headers']['content-disposition']), $what . ': The headers of the download were sent');

		$errors = $app->errors();
		check(\count($errors) === 1 && \str_contains($errors[0], \strlen(PRINTED) . ' bytes are left in or below the output buffer "default output handler"'), $what . ': Logged ' . \json_encode($errors));
	}
});

$server->stop();
done();
