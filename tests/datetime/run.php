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

namespace CitOmni\Http\Tests\Datetime;

use CitOmni\Http\Service\Datetime;
use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;
use function CitOmni\Http\Tests\Support\check;
use function CitOmni\Http\Tests\Support\done;
use function CitOmni\Http\Tests\Support\failWithout;
use function CitOmni\Http\Tests\Support\skipWithout;
use function CitOmni\Http\Tests\Support\test;
use function CitOmni\Http\Tests\Support\throws;

/*
 * Isolated suite for the datetime service and its template helpers: in which timezone a moment is
 * read and shown, and a local time that is shown as it was typed.
 *
 * Usage:
 *   php tests/datetime/run.php
 *
 * Notes:
 * - Needs citomni/kernel and citomni/testing in CITOMNI_TEST_VENDOR. It is skipped without the
 *   first and fails without the second.
 * - PHP is in a timezone that is neither UTC nor that of an app, so a case cannot pass because the
 *   service took PHP's.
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

\date_default_timezone_set('Asia/Kathmandu');


/** Pattern of most cases: the date, the time and the offset from UTC that it has. */
const PATTERN = 'dd-MM-yyyy HH:mm:ss xxx';

// Summer time of 2026 is from 29 March to 25 October, and both changes come at 01:00 UTC.
$directory = TempDir::create('http_datetime');
\mkdir($directory . '/files/templates', 0700, true);
\file_put_contents($directory . '/files/templates/times.html', "{{ \$dt(\$moment, 'd. MMMM yyyy HH:mm') }}|{{ \$dt(\$date, 'EEEE d. MMMM') }}|{{ \$dtLocal(\$local, 'd. MMMM yyyy HH:mm') }}|{{ \$dtLocal(\$local, 'MMMM', 'en_US') }}");

$testApp = new TestApp($directory . '/app', [], ['locale' => ['timezone' => 'Europe/Copenhagen', 'icu_locale' => 'da_DK']], files: $directory . '/files');
$datetime = $testApp->app()->datetime;


/**
 * Fail the current case unless each value is shown as expected.
 *
 * @param  Datetime  $datetime
 * @param  list<array{0:null|string|int|\DateTimeInterface,1:string}>  $expected  Pairs of a value for format() and its text.
 * @param  string|null  $tzName  Timezone for format().
 * @return void
 * @throws \CitOmni\Http\Tests\Support\CheckFailed  At the first text that is another one.
 */
function checkShown(Datetime $datetime, array $expected, ?string $tzName = null): void {
	foreach ($expected as [$when, $text]) {
		$shown = $datetime->format($when, PATTERN, $tzName);

		check($shown === $text, \var_export($when instanceof \DateTimeInterface ? $when->format('c e') : $when, true) . ' is shown as ' . $shown . ' and not as ' . $text);
	}
}


// -- 1. Moments ---------------------------------------------------

test('A string without a timezone is a moment in UTC, shown in the app timezone', function () use ($datetime): void {
	checkShown($datetime, [
		['2026-12-24 07:00:00', '24-12-2026 08:00:00 +01:00'],
		['2026-07-01 06:00:00', '01-07-2026 08:00:00 +02:00'],
		['2026-12-24 07:00:00.123456', '24-12-2026 08:00:00 +01:00'],
		['2026-12-24T07:00', '24-12-2026 08:00:00 +01:00'],
		['24-12-2026 07:00', '24-12-2026 08:00:00 +01:00'],
		['2026-12-24 00:00:00', '24-12-2026 01:00:00 +01:00'],
		['Thu, 24 Dec 2026 00:00:00', '24-12-2026 01:00:00 +01:00'],
		['2026-12-31 23:30:00', '01-01-2027 00:30:00 +01:00'],
	]);
});

test('Both moments of an hour that comes twice are shown with that hour, each with its own offset', function () use ($datetime): void {
	checkShown($datetime, [
		['2026-10-24 23:59:59', '25-10-2026 01:59:59 +02:00'],
		['2026-10-25 00:30:00', '25-10-2026 02:30:00 +02:00'],
		['2026-10-25 00:59:59', '25-10-2026 02:59:59 +02:00'],
		['2026-10-25 01:00:00', '25-10-2026 02:00:00 +01:00'],
		['2026-10-25 01:30:00', '25-10-2026 02:30:00 +01:00'],
		['2026-10-25 02:00:00', '25-10-2026 03:00:00 +01:00'],
	]);
});

test('The moments beside an hour that is skipped are shown an hour apart', function () use ($datetime): void {
	checkShown($datetime, [
		['2026-03-29 00:59:59', '29-03-2026 01:59:59 +01:00'],
		['2026-03-29 01:00:00', '29-03-2026 03:00:00 +02:00'],
	]);
});

test('A date stays on its day, on both sides of UTC', function () use ($testApp): void {
	foreach (['Pacific/Pago_Pago', 'America/New_York', 'UTC', 'Europe/Copenhagen', 'Pacific/Kiritimati'] as $zone) {
		$datetime = $testApp->app(['locale' => ['timezone' => $zone]])->datetime;

		// PHP gives the last form an hour, because it has the name of a weekday.
		foreach (['2026-12-24', '24.12.2026', '24 December 2026', 'Thursday, 24 December 2026'] as $date) {
			$shown = $datetime->format($date, 'yyyy-MM-dd HH:mm');

			check($shown === '2026-12-24 00:00', $date . ' in an app in ' . $zone . ' is shown as ' . $shown);
		}
	}
});

test('A date stays on its day also in a timezone that the call names', function () use ($datetime): void {
	foreach (['Pacific/Pago_Pago', 'UTC', 'Pacific/Kiritimati'] as $tzName) {
		foreach (['2026-12-24', 'Thursday, 24 December 2026'] as $date) {
			$shown = $datetime->format($date, 'yyyy-MM-dd HH:mm', $tzName);

			check($shown === '2026-12-24 00:00', $date . ' in ' . $tzName . ' is shown as ' . $shown);
		}
	}
});

test('A date is shown as it is also where the day, or its midnight, was skipped', function () use ($testApp, $datetime): void {
	// Samoa and Kwajalein moved across the date line on these days, and Chile sets its clocks at midnight.
	foreach (['Pacific/Apia' => '2011-12-30', 'Pacific/Kwajalein' => '1993-08-21', 'America/Santiago' => '2026-09-06'] as $zone => $date) {
		foreach ([
			'named by the call' => $datetime->format($date, 'yyyy-MM-dd HH:mm', $zone),
			'of the app'        => $testApp->app(['locale' => ['timezone' => $zone]])->datetime->format($date, 'yyyy-MM-dd HH:mm'),
		] as $whose => $shown) {
			check($shown === $date . ' 00:00', $date . ' with ' . $zone . ' as the timezone ' . $whose . ' is shown as ' . $shown);
		}
	}
});

test('A time of day without a date is a local time, which a timezone that the call names converts', function () use ($datetime): void {
	$local = new \DateTimeImmutable('10:00', new \DateTimeZone('Europe/Copenhagen'));

	foreach ([null, 'America/New_York'] as $tzName) {
		$expected = ($tzName === null ? $local : $local->setTimezone(new \DateTimeZone($tzName)))->format('H:i P');
		$shown = $datetime->format('10:00', 'HH:mm xxx', $tzName);

		check($shown === $expected, 'with ' . \var_export($tzName, true) . ', it is shown as ' . $shown . ' and not as ' . $expected);
	}
});

test('A string that names its timezone, an object, an int and null keep their meaning', function () use ($datetime): void {
	checkShown($datetime, [
		['2026-12-24 07:00:00 America/New_York', '24-12-2026 07:00:00 -05:00'],
		['2026-12-24 07:00:00 UTC', '24-12-2026 07:00:00 +00:00'],
		[new \DateTimeImmutable('2026-12-24 07:00:00', new \DateTimeZone('America/New_York')), '24-12-2026 07:00:00 -05:00'],
		[new \DateTime('2026-12-24 07:00:00', new \DateTimeZone('UTC')), '24-12-2026 07:00:00 +00:00'],
		[1766531400, '24-12-2025 00:10:00 +01:00'],
	]);

	$before = \time();
	$shown = new \DateTimeImmutable($datetime->format(null, 'yyyy-MM-dd HH:mm:ss'), new \DateTimeZone('Europe/Copenhagen'))->getTimestamp();

	check($shown >= $before && $shown <= \time(), 'null is shown as another time than now');
	// ICU knows no timezone with the name of an offset.
	throws(\IntlException::class, static fn() => $datetime->format('2026-12-24T07:00:00+02:00', PATTERN));
	throws(\DateMalformedStringException::class, static fn() => $datetime->format('no time', PATTERN));
});

test('A timezone that the call names shows the same moment there', function () use ($datetime): void {
	checkShown($datetime, [
		['2026-12-24 07:00:00', '24-12-2026 02:00:00 -05:00'],
		['2026-12-24 07:00:00 Europe/Copenhagen', '24-12-2026 01:00:00 -05:00'],
		[1766531400, '23-12-2025 18:10:00 -05:00'],
	], 'America/New_York');
});

test('The options of the service win over cfg, and the last resort is UTC and en_US', function () use ($testApp): void {
	$app = $testApp->app(
		['locale' => ['timezone' => 'Europe/Copenhagen', 'icu_locale' => 'da-DK']],
		['otherDatetime' => ['class' => Datetime::class, 'options' => ['timezone' => 'America/New_York', 'icu_locale' => 'de_DE']]]
	);
	$pattern = 'EEEE HH:mm';

	check($app->datetime->format('2026-12-24 07:00:00', $pattern) === 'torsdag 08:00', 'cfg: ' . $app->datetime->format('2026-12-24 07:00:00', $pattern));
	check($app->otherDatetime->format('2026-12-24 07:00:00', $pattern) === 'Donnerstag 02:00', 'options: ' . $app->otherDatetime->format('2026-12-24 07:00:00', $pattern));

	$datetime = $testApp->app(['locale' => ['timezone' => null, 'icu_locale' => '']])->datetime;
	check($datetime->format('2026-12-24 07:00:00', $pattern) === 'Thursday 07:00', 'neither: ' . $datetime->format('2026-12-24 07:00:00', $pattern));
});


// -- 2. Local times -----------------------------------------------

test('formatLocal() shows a local time as it was typed, also in an hour that is skipped or comes twice', function () use ($datetime): void {
	foreach ([
		'2026-12-24 20:00:00' => '24-12-2026 20:00',
		'2026-07-01 20:00:00' => '01-07-2026 20:00',
		'2026-03-29 02:30:00' => '29-03-2026 02:30',
		'2026-10-25 02:30:00' => '25-10-2026 02:30',
		'2026-12-31 23:59:59' => '31-12-2026 23:59',
		'2026-12-24'          => '24-12-2026 00:00',
	] as $local => $expected) {
		$shown = $datetime->formatLocal($local, 'dd-MM-yyyy HH:mm');

		check($shown === $expected, $local . ' is shown as ' . $shown);
	}

	check($datetime->formatLocal('2026-12-24 20:00:00', 'EEEE') === 'torsdag', 'another locale than the default: ' . $datetime->formatLocal('2026-12-24 20:00:00', 'EEEE'));
	check($datetime->formatLocal('2026-12-24 20:00:00', 'EEEE', 'de-DE') === 'Donnerstag', 'another locale than the given: ' . $datetime->formatLocal('2026-12-24 20:00:00', 'EEEE', 'de-DE'));
});

test('formatLocal() refuses a text that is empty or no time', function () use ($datetime): void {
	foreach (['', 'no time'] as $local) {
		throws(\DateMalformedStringException::class, static fn() => $datetime->formatLocal($local, 'HH:mm'));
	}
});


// -- 3. Template helpers ------------------------------------------

test('$dt() shows a moment in local time and a date on its day, and $dtLocal() a local time as typed', function () use ($testApp): void {
	$html = $testApp->app()->tplEngine->renderToString('times.html@app', ['moment' => '2026-10-25 01:30:00', 'date' => '2026-12-24', 'local' => '2026-10-25 20:00:00']);

	check($html === '25. oktober 2026 02:30|torsdag 24. december|25. oktober 2026 20:00|October', 'rendered: ' . $html);
});

done();
