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

namespace CitOmni\Http\Tests\MaintenanceGuard;

use CitOmni\Testing\HttpServer;
use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;
use function CitOmni\Http\Tests\Support\check;
use function CitOmni\Http\Tests\Support\done;
use function CitOmni\Http\Tests\Support\failWithout;
use function CitOmni\Http\Tests\Support\skipWithout;
use function CitOmni\Http\Tests\Support\test;

/*
 * Isolated suite for guard() of the maintenance service: which requests an app still answers while
 * maintenance is on.
 *
 * Usage:
 *   php tests/maintenance-guard/run.php
 *
 * Notes:
 * - Needs citomni/kernel and citomni/testing in CITOMNI_TEST_VENDOR. It is skipped without the
 *   first and fails without the second.
 * - The requests go through the real Kernel and the real Router in PHP's built-in web server, so an
 *   endpoint that answers has passed the guard, and the Router has found its route.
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


/** Address on the allowlist of the maintenance flag. */
const ALLOWED = '203.0.113.7';

/** Retry-After of the maintenance flag in seconds, which tells the 503 of the guard from any other. */
const RETRY_AFTER = 1234;

$directory = TempDir::create('http_maintenance_guard');

// Both apps read one flag, so one call switches maintenance on for them, before a server reads it.
$cfg = ['maintenance' => ['flag' => ['path' => $directory . '/maintenance.php']]];
$app = new TestApp($directory . '/app', [], $cfg);
$foldingApp = new TestApp($directory . '/folding', [], $cfg + ['http' => ['router_case_insensitive' => true]]);
$app->app()->maintenance->setRetryAfter(RETRY_AFTER)->enable([ALLOWED]);

$server = $app->serve(__DIR__ . '/server.php');
$foldingServer = $foldingApp->serve(__DIR__ . '/server.php');


/**
 * Fail the current case unless the app answers a request with 200.
 *
 * @param  HttpServer  $server  Server of the app.
 * @param  string  $path  Request path.
 * @param  array<string,string>  $setup  Request headers for server.php.
 * @return void
 * @throws \CitOmni\Http\Tests\Support\CheckFailed  When the status is another one.
 */
function checkAnswered(HttpServer $server, string $path, array $setup = []): void {
	$status = $server->request('GET', $path, $setup)['status'];

	check($status === 200, $path . ' was answered with ' . $status . ($setup === [] ? '' : ', with ' . \json_encode($setup, \JSON_UNESCAPED_SLASHES)));
}


/**
 * Fail the current case unless the guard stops a request.
 *
 * @param  HttpServer  $server  Server of the app.
 * @param  string  $path  Request path.
 * @param  array<string,string>  $setup  Request headers for server.php.
 * @return void
 * @throws \CitOmni\Http\Tests\Support\CheckFailed  When the answer is not the 503 of the guard.
 */
function checkStopped(HttpServer $server, string $path, array $setup = []): void {
	$answer = $server->request('GET', $path, $setup);

	check($answer['status'] === 503 && ($answer['headers']['retry-after'] ?? '') === (string)RETRY_AFTER, $path . ' was answered with ' . $answer['status'] . ', Retry-After "' . ($answer['headers']['retry-after'] ?? '') . '"');
}


// -- 1. What the guard lets through -------------------------------

test('A system endpoint answers under maintenance, and every other path gets the 503 of the guard', function () use ($app, $server): void {
	checkAnswered($server, '/_system/health');
	checkAnswered($server, '/_system/health?x=1');

	foreach (['/', '/member/home.html', '/_system', '/_systems/health', '/member/_system/health', '/?next=/_system/health'] as $path) {
		checkStopped($server, $path);
	}

	check(($errors = $app->errors()) === [], 'Logged: ' . \implode(' | ', $errors));
});

test('An address on the allowlist reaches every path, and another address does not', function () use ($server): void {
	checkAnswered($server, '/', ['X-Test-Address' => ALLOWED]);
	checkStopped($server, '/', ['X-Test-Address' => '203.0.113.8']);
});


// -- 2. The path is that of the Router ----------------------------

test('A system endpoint answers for an app at the web root, below a path and behind a proxy', function () use ($server): void {
	$setups = [
		// Public root URL, SCRIPT_NAME, request path.
		['https://example.test', '/index.php', '/_system/health'],                     // At the web root.
		['https://example.test', '/public/index.php', '/_system/health'],              // At the web root, with public/ below it.
		['https://example.test/app', '/app/public/index.php', '/app/_system/health'],  // At /app.
		['https://example.test/app', '/index.php', '/_system/health'],                 // At /app, behind a proxy that takes /app off.
		['https://example.test', '/app/public/index.php', '/app/_system/health'],      // At /app, and published at the web root by a proxy.
	];

	foreach ($setups as [$root, $script, $path]) {
		checkAnswered($server, $path, ['X-Test-Root' => $root, 'X-Test-Script' => $script]);
	}
});

test('A system endpoint answers when only the public root URL has the path of the app', function () use ($server): void {
	checkAnswered($server, '/app/_system/health', ['X-Test-Root' => 'https://example.test/app', 'X-Test-Script' => '/index.php']);
});

test('A system endpoint answers when the request spells the path of the app in another letter case', function () use ($server): void {
	checkAnswered($server, '/App/_system/health', ['X-Test-Root' => 'https://example.test/app', 'X-Test-Script' => '/app/public/index.php']);
	checkAnswered($server, '/app/_system/health', ['X-Test-Root' => 'https://example.test', 'X-Test-Script' => '/App/public/index.php']);
});

test('The guard reads percent-escapes and trailing slashes as the Router does', function () use ($server): void {
	foreach (['/%5Fsystem/health', '/_system%2Fhealth', '/_system/health/'] as $path) {
		checkAnswered($server, $path);
	}

	// The Router reads it as /_system, which is not below /_system/.
	checkStopped($server, '/_system/');
});

test('A system endpoint answers in another letter case only with http.router_case_insensitive', function () use ($server, $foldingServer): void {
	checkAnswered($foldingServer, '/_SYSTEM/Health');
	checkStopped($foldingServer, '/Member/home.html');
	checkStopped($server, '/_SYSTEM/Health');
});

done();
