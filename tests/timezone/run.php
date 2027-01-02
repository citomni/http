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

namespace CitOmni\Http\Tests\Timezone;

use CitOmni\Testing\HttpServer;
use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;
use function CitOmni\Http\Tests\Support\check;
use function CitOmni\Http\Tests\Support\done;
use function CitOmni\Http\Tests\Support\failWithout;
use function CitOmni\Http\Tests\Support\skipWithout;
use function CitOmni\Http\Tests\Support\test;

/*
 * Isolated suite for the timezones of a served app: PHP is in UTC after boot, the system endpoints
 * tell both timezones, and what a visitor reads on the maintenance page and on the error page is in
 * local time, while the error log is in UTC.
 *
 * Usage:
 *   php tests/timezone/run.php
 *
 * Notes:
 * - Needs citomni/kernel and citomni/testing in CITOMNI_TEST_VENDOR. It is skipped without the
 *   first and fails without the second.
 * - The requests go through the real Kernel in PHP's built-in web server, whose date.timezone is
 *   neither UTC nor the timezone of the app.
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


/** Timezone of the app, at least one hour ahead of UTC all year. */
const ZONE = 'Europe/Copenhagen';

/** INI settings of the servers: a timezone that neither PHP nor the app is to have after boot. */
const INI = ['date.timezone' => 'Asia/Kathmandu'];

/** Retry-After of the maintenance flag in seconds. */
const RETRY_AFTER = 5400;

$directory = TempDir::create('http_timezone');
$app = new TestApp($directory . '/app', [], ['locale' => ['timezone' => ZONE]]);
$server = $app->serve(\dirname(__DIR__) . '/autoload.php', INI);


/**
 * Write a time as the clocks in the app's timezone show it.
 *
 * @param  int  $time  Unix timestamp.
 * @param  string  $format  Format for \DateTimeImmutable::format().
 * @return string
 */
function local(int $time, string $format): string {
	return new \DateTimeImmutable('@' . $time)->setTimezone(new \DateTimeZone(ZONE))->format($format);
}


/**
 * Get a page, and read the value that it shows under a label.
 *
 * @param  HttpServer  $server  Server of the app.
 * @param  string  $path  Request path.
 * @param  int  $status  Expected HTTP status.
 * @param  string  $label  Text of the dt element before the value.
 * @return string  Text of the dd element.
 * @throws \CitOmni\Http\Tests\Support\CheckFailed  When the page has another status or no such value.
 */
function shown(HttpServer $server, string $path, int $status, string $label): string {
	$answer = $server->request('GET', $path, ['Accept' => 'text/html']);

	check($answer['status'] === $status, $path . ' was answered with ' . $answer['status']);
	check(\preg_match('~<dt>' . \preg_quote($label, '~') . '</dt>\s*<dd>([^<]*)</dd>~', $answer['body'], $match) === 1, $path . ' shows no "' . $label . '"');

	return $match[1];
}


// -- 1. System endpoints -------------------------------------------

test('PHP is in UTC after boot, and /_system/time and /_system/health tell both timezones', function () use ($server): void {
	$before = \time();
	$time = \json_decode($server->request('GET', '/_system/time')['body'], true, 512, \JSON_THROW_ON_ERROR);
	$health = \json_decode($server->request('GET', '/_system/health')['body'], true, 512, \JSON_THROW_ON_ERROR);
	$after = \time();

	check([$time['timezone'], $time['timezone_local']] === ['UTC', ZONE], '/_system/time tells ' . $time['timezone'] . ' and ' . $time['timezone_local']);
	check([$health['timezone'], $health['timezone_local']] === ['UTC', ZONE], '/_system/health tells ' . $health['timezone'] . ' and ' . $health['timezone_local']);

	$now = new \DateTimeImmutable($time['time_utc'])->getTimestamp();
	check($now >= $before && $now <= $after, 'time_utc is another time than now: ' . $time['time_utc']);
	check($time['time_utc'] === \gmdate('c', $now) && $time['time_local'] === local($now, 'c'), 'not one moment in both timezones: ' . $time['time_utc'] . ' and ' . $time['time_local']);
	check(\str_ends_with($health['server_time_utc'], '+00:00'), 'server_time_utc is not in UTC: ' . $health['server_time_utc']);
});


// -- 2. What a visitor reads ----------------------------------------

test('The maintenance page tells in local time when the site is back', function () use ($directory): void {
	// An app of its own, because OPcache may keep a flag that a server has read.
	$app = new TestApp($directory . '/maintenance', [], ['locale' => ['timezone' => ZONE]]);
	$app->app()->maintenance->setRetryAfter(RETRY_AFTER)->enable([]);
	$server = $app->serve(\dirname(__DIR__) . '/autoload.php', INI);

	$before = local(\time() + RETRY_AFTER, 'Y-m-d H:i');
	$resumeAt = shown($server, '/', 503, 'Expected back:');
	$after = local(\time() + RETRY_AFTER, 'Y-m-d H:i');

	check($resumeAt === $before || $resumeAt === $after, 'it says ' . $resumeAt . ' and not ' . $before);
});

test('The error page tells the time in local time with its timezone, and the error log in UTC', function () use ($app, $server): void {
	$before = \time();
	$shown = shown($server, '/missing.html', 404, 'Timestamp:');
	$after = \time();

	check($shown >= local($before, 'Y-m-d H:i:s T') && $shown <= local($after, 'Y-m-d H:i:s T'), 'the page says ' . $shown . ' and not ' . local($before, 'Y-m-d H:i:s T'));

	$line = (string)\file($app->root . '/var/logs/http_router_404.jsonl', \FILE_IGNORE_NEW_LINES)[0];
	$logged = \json_decode($line, true, 512, \JSON_THROW_ON_ERROR)['ts'];
	check($logged >= \gmdate('c', $before) && $logged <= \gmdate('c', $after), 'the log says ' . $logged . ' and not ' . \gmdate('c', $before));
});

test('An app whose timezone stops the boot still gets its error page, with the time in UTC', function () use ($directory): void {
	$app = new TestApp($directory . '/invalid', [], ['locale' => ['timezone' => 'Mars/Olympus_Mons']]);
	$server = $app->serve(\dirname(__DIR__) . '/autoload.php', INI);

	$before = \gmdate('Y-m-d H:i:s');
	$shown = shown($server, '/', 500, 'Timestamp:');
	$after = \gmdate('Y-m-d H:i:s');

	check($shown >= $before . ' UTC' && $shown <= $after . ' UTC', 'the page says ' . $shown . ' and not ' . $before . ' UTC');
	check(($errors = $app->errors()) === ['Invalid timezone: Mars/Olympus_Mons'], 'Logged: ' . \implode(' | ', $errors));
});

done();
