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

namespace CitOmni\Http\Service;

use CitOmni\Kernel\Service\BaseService;


/**
 * Datetime: Service that formats dates and times as localized text with ICU patterns.
 *
 * Gives templates and controllers locale-aware date text, with a locale and a timezone per
 * call, so one page can show several locales. Choosing the pattern for a context belongs to
 * the caller, and reading a time that a person typed to LocalTime of citomni/kernel.
 *
 * Rules:
 * - Read a stored moment in UTC, and show it in the app's timezone. Never take PHP's timezone for
 *   either.
 * - Never convert what is no moment, such as a date.
 * - Never change process-wide state: No setlocale(), Locale::setDefault() or
 *   date_default_timezone_set(). Pass the locale and timezone to each formatter.
 * - Build formatters only in format(), so every formatter is cached by locale, timezone
 *   and pattern.
 * - Set the defaults only in init().
 * - Do no I/O of its own: No files, logs or other services.
 */
class Datetime extends BaseService {

	/** ICU locale, in underscore form, for calls that give none. */
	private string $defaultLocale = 'en_US';

	/** Timezone to show a moment in when neither the call nor the moment names one. */
	private \DateTimeZone $defaultTz;

	/** Timezone to read a stored moment in, and to show a date or a local time in without converting it. */
	private \DateTimeZone $utc;

	/** @var array<string,\IntlDateFormatter> Formatters by "locale|timezone|pattern". */
	private array $cache = [];


	/**
	 * Read the default locale and timezone once.
	 *
	 * Behavior:
	 * - The icu_locale option wins over cfg locale.icu_locale, then en_US. Hyphens become
	 *   underscores.
	 * - The timezone option wins over cfg locale.timezone, then UTC.
	 * - An empty option or cfg value counts as missing.
	 *
	 * @return void
	 * @throws \RuntimeException  When ext-intl is not loaded.
	 * @throws \DateInvalidTimeZoneException  When the timezone option or cfg locale.timezone is not a valid timezone.
	 * @see \CitOmni\Kernel\Service\BaseService::__construct()  Calls it once per instance.
	 */
	protected function init(): void {
		if (!\class_exists(\IntlDateFormatter::class)) {
			throw new \RuntimeException('PHP intl extension is required for Datetime service.');
		}

		$opt = $this->options;
		$this->options = [];

		$locale   = (string)($opt['icu_locale'] ?? '') ?: (string)($this->app->cfg->locale->icu_locale ?? '');
		$timezone = (string)($opt['timezone'] ?? '') ?: (string)($this->app->cfg->locale->timezone ?? '');

		$this->defaultLocale = $this->normalizeIcuLocale($locale);
		$this->defaultTz     = new \DateTimeZone($timezone ?: 'UTC');
		$this->utc           = new \DateTimeZone('UTC');
	}


	/**
	 * Format a moment or a date as localized text with an ICU pattern.
	 *
	 * Behavior:
	 * - A string with a date and a time of day, but no timezone, is a moment in UTC, as a datetime
	 *   column returns it.
	 * - A string with a date alone is no moment. It is shown as it is, at midnight, in every
	 *   timezone: also where the day, or its midnight, was skipped.
	 * - Any other string without a timezone, such as 'tomorrow 08:00', is read in the default
	 *   timezone.
	 * - $tzName decides where a moment is shown, never how $when is read. Without it, an object, and
	 *   a string that names a timezone or an offset, is shown in its own, and everything else in the
	 *   default timezone.
	 * - Uses $locale when given; otherwise the default locale.
	 *
	 * Notes:
	 * - An object that was made without a timezone has that of PHP. Give the stored string instead,
	 *   or an object from LocalTime of citomni/kernel.
	 * - A timezone in the pattern, such as z, gives UTC for a date alone, which says nothing about it.
	 * - A locale that ICU cannot load makes ext-intl throw instead of returning ''.
	 *
	 * Typical usage:
	 *   $label = $this->app->datetime->format($article['published_at'], 'd. MMMM yyyy HH:mm');
	 *
	 * @param  null|string|int|\DateTimeInterface  $when  Null or '' for now; a string any DateTimeImmutable accepts; an int as a Unix timestamp in seconds.
	 * @param  string  $pattern  ICU date pattern, such as 'EEEE d. MMMM yyyy'.
	 * @param  string|null  $tzName  Timezone identifier to show a moment in; null or '' for none.
	 * @param  string|null  $locale  ICU locale with hyphens or underscores; null for the default locale.
	 * @return string  The text; '' when ICU cannot format with the pattern.
	 * @throws \DateMalformedStringException  When $when is a string that cannot be parsed.
	 * @throws \DateInvalidTimeZoneException  When $tzName is not a valid timezone.
	 * @throws \IntlException  When $pattern is not valid UTF-8, or the timezone to format in is one that ICU does not know, such as an offset like +02:00.
	 * @see \CitOmni\Http\Service\Datetime::formatLocal()  For the value of a _local column, which is no moment.
	 */
	public function format(null|string|int|\DateTimeInterface $when, string $pattern, ?string $tzName = null, ?string $locale = null): string {
		$dt  = $this->normalizeWhen($when, $tzName !== null && $tzName !== '' ? new \DateTimeZone($tzName) : null);
		$loc = $this->normalizeIcuLocale($locale ?? $this->defaultLocale);
		$tz  = $dt->getTimezone()->getName();

		$key = $loc . '|' . $tz . '|' . $pattern;
		$fmt = $this->cache[$key] ??= new \IntlDateFormatter(
			$loc,
			\IntlDateFormatter::NONE,
			\IntlDateFormatter::NONE,
			$tz,
			\IntlDateFormatter::GREGORIAN,
			$pattern
		);

		$out = $fmt->format($dt);
		return \is_string($out) ? $out : '';
	}


	/**
	 * Format a local time as it was typed, as localized text with an ICU pattern.
	 *
	 * For the value of a _local column, such as when a concert begins. It is what a clock on the
	 * wall shows and no moment, so it has no timezone and is never converted.
	 *
	 * Behavior:
	 * - Shows the date and the time of day of $local unchanged, also a time that the clocks of the
	 *   app's timezone skip.
	 * - Uses $locale when given; otherwise the default locale.
	 *
	 * Notes:
	 * - A timezone in the pattern, such as z, gives UTC, which says nothing about the value.
	 *
	 * Typical usage:
	 *   $label = $this->app->datetime->formatLocal($concert['start_local'], 'EEEE d. MMMM HH:mm');
	 *
	 * @param  string  $local  Date and time without a timezone, as a _local column returns it.
	 * @param  string  $pattern  ICU date pattern, such as 'EEEE d. MMMM yyyy'.
	 * @param  string|null  $locale  ICU locale with hyphens or underscores; null for the default locale.
	 * @return string  The text; '' when ICU cannot format with the pattern.
	 * @throws \DateMalformedStringException  When $local is '' or cannot be parsed.
	 * @throws \IntlException  When $pattern is not valid UTF-8.
	 */
	public function formatLocal(string $local, string $pattern, ?string $locale = null): string {
		// DateTimeImmutable takes '' for now, which no column holds.
		if ($local === '') {
			throw new \DateMalformedStringException('A local time must not be empty.');
		}

		return $this->format(new \DateTimeImmutable($local, $this->utc), $pattern, null, $locale);
	}


	/**
	 * Format the current time as localized text with an ICU pattern.
	 *
	 * Typical usage:
	 *   $clock = $this->app->datetime->now('HH:mm');
	 *
	 * @param  string  $pattern  ICU date pattern.
	 * @param  string|null  $tzName  Timezone identifier; null or '' for the default timezone.
	 * @param  string|null  $locale  ICU locale with hyphens or underscores; null for the default locale.
	 * @return string  The text; '' when ICU cannot format with the pattern.
	 * @throws \DateInvalidTimeZoneException  When $tzName is not a valid timezone.
	 * @throws \IntlException  When $pattern is not valid UTF-8, or the timezone is one that ICU does not know, such as an offset like +02:00.
	 * @see \CitOmni\Http\Service\Datetime::format()  How the locale and the timezone are applied.
	 */
	public function now(string $pattern, ?string $tzName = null, ?string $locale = null): string {
		return $this->format(null, $pattern, $tzName, $locale);
	}


	/**
	 * Return the localized name of a month, in the form for a name that stands alone.
	 *
	 * Behavior:
	 * - Uses the ICU stand-alone month patterns: LLLL for 'full', LLL for 'short' and L for
	 *   'narrow'. ICU formats L as the month number, such as 12, not as a letter.
	 * - Any other $form gives the full name.
	 *
	 * Typical usage:
	 *   $name = $this->app->datetime->month(12, 'short', 'sv_SE');
	 *
	 * @param  int  $month  1 to 12.
	 * @param  string|null  $form  'full', 'short' or 'narrow'; null for 'full'.
	 * @param  string|null  $locale  ICU locale with hyphens or underscores; null for the default locale.
	 * @return string  The name; a short name ends with a dot in some locales. '' when ICU cannot format it.
	 * @throws \InvalidArgumentException  When $month is outside 1 to 12.
	 * @throws \IntlException  When the default timezone is one that ICU does not know, such as an offset like +02:00.
	 * @see \CitOmni\Http\Service\Datetime::format()  How the locale is applied.
	 */
	public function month(int $month, ?string $form = null, ?string $locale = null): string {
		if ($month < 1 || $month > 12) {
			throw new \InvalidArgumentException('Month must be 1..12.');
		}
		// Stand-alone forms: Some languages inflect a month name inside a date, and here it stands alone.
		$choice  = $form ?? 'full';
		$pattern = match ($choice) {
			'short'  => 'LLL',
			'narrow' => 'L',
			default  => 'LLLL',
		};

		$dt = (new \DateTimeImmutable('2000-01-15 12:00:00', $this->defaultTz))->setDate(2000, $month, 15);

		$out = $this->format($dt, $pattern, null, $locale);

		return $out;
	}


	/**
	 * Return the localized name of a weekday.
	 *
	 * Behavior:
	 * - Uses the ICU format patterns EEEE for 'full', EEE for 'short' and E for 'narrow'.
	 *   ICU formats E like EEE, as the abbreviated name, not as one letter.
	 * - Any other $form gives the full name.
	 *
	 * Typical usage:
	 *   $name = $this->app->datetime->weekday(3, 'short', 'en_US');
	 *
	 * @param  int  $isoWeekday  ISO-8601 weekday: 1 for Monday to 7 for Sunday.
	 * @param  string|null  $form  'full', 'short' or 'narrow'; null for 'full'.
	 * @param  string|null  $locale  ICU locale with hyphens or underscores; null for the default locale.
	 * @return string  The name; a short name ends with a dot in some locales. '' when ICU cannot format it.
	 * @throws \InvalidArgumentException  When $isoWeekday is outside 1 to 7.
	 * @throws \IntlException  When the default timezone is one that ICU does not know, such as an offset like +02:00.
	 * @see \CitOmni\Http\Service\Datetime::format()  How the locale is applied.
	 */
	public function weekday(int $isoWeekday, ?string $form = null, ?string $locale = null): string {
		if ($isoWeekday < 1 || $isoWeekday > 7) {
			throw new \InvalidArgumentException('ISO weekday must be 1..7.');
		}
		$choice  = $form ?? 'full';
		$pattern = match ($choice) {
			'short'  => 'EEE',
			'narrow' => 'E',
			default  => 'EEEE',
		};

		// 2000-01-03 was a Monday.
		$base = new \DateTimeImmutable('2000-01-03 12:00:00', $this->defaultTz);
		$dt   = $base->modify('+' . ($isoWeekday - 1) . ' days');

		$out = $this->format($dt, $pattern, null, $locale);

		return $out;
	}

	



	// ----------------------------------------------------------------
	// Internal helpers
	// ----------------------------------------------------------------


	/**
	 * Convert what format() takes to an object in the timezone to show it in.
	 *
	 * Behavior:
	 * - A string with a date alone: That date at midnight in UTC, whatever $tz is.
	 * - A string with a date and a time of day, but no timezone: Read in UTC, and returned in $tz or
	 *   the default timezone.
	 * - An object, and a string that names a timezone or an offset: In $tz or its own.
	 * - An int, which is a Unix timestamp in seconds, and null and '', which are now: In $tz or the
	 *   default timezone.
	 * - Any other string: Read in the default timezone, and returned in $tz or there.
	 *
	 * @param  null|string|int|\DateTimeInterface  $when
	 * @param  \DateTimeZone|null  $tz  Timezone to show a moment in; null when the call names none.
	 * @return \DateTimeImmutable
	 * @throws \DateMalformedStringException  When $when is a string that cannot be parsed.
	 */
	private function normalizeWhen(null|string|int|\DateTimeInterface $when, ?\DateTimeZone $tz): \DateTimeImmutable {
		if (\is_string($when) && $when !== '') {
			// date_parse() reads a string as DateTimeImmutable does, and gives false for what it lacks.
			$parts = \date_parse($when);

			if ($parts['year'] !== false && !$parts['is_localtime']) {
				// The name of a weekday makes the hour 0 too, as in Thursday, 24 December 2026. Only a time
				// that the string has itself is in conflict with a second one.
				$isDate = $parts['hour'] === false || ($parts['hour'] === 0 && \date_parse($when . ' 00:00')['error_count'] === 0);

				// A date stays in UTC, which skips neither a day nor a midnight. Other timezones do both,
				// and PHP then moves the date on: In Pacific/Apia, 30 December 2011 becomes the 31st.
				$dt = new \DateTimeImmutable($when, $this->utc);
				return $isDate ? $dt : $dt->setTimezone($tz ?? $this->defaultTz);
			}

			$dt = new \DateTimeImmutable($when, $this->defaultTz);
		} elseif ($when instanceof \DateTimeImmutable) {
			$dt = $when;
		} elseif ($when instanceof \DateTimeInterface) {
			$dt = \DateTimeImmutable::createFromInterface($when);
		} elseif (\is_int($when)) {
			$dt = (new \DateTimeImmutable('@' . $when))->setTimezone($this->defaultTz);
		} else {
			$dt = new \DateTimeImmutable('now', $this->defaultTz);
		}

		return $tz === null ? $dt : $dt->setTimezone($tz);
	}


	/**
	 * Convert a locale to the underscore form, such as da-DK to da_DK.
	 *
	 * @param  string  $loc  Locale with hyphens or underscores.
	 * @return string  Trimmed, with hyphens replaced by underscores; en_US when empty.
	 */
	private function normalizeIcuLocale(string $loc): string {
		$loc = \str_replace('-', '_', \trim($loc));
		return $loc !== '' ? $loc : 'en_US';
	}
}
