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

namespace CitOmni\Http\Util;


/**
 * PositiveInt: Util with the pure function that reads a positive int from a request value.
 *
 * Keeps the decision of which values are a positive int in one place, so every caller accepts
 * the same ones for an id, a version or a page number. What an invalid value leads to, such as
 * a 404 or a field error, belongs to the caller.
 *
 * Rules:
 * - Pure: Every result depends only on the arguments.
 * - Strict: Refuse a number that is written in another way than PHP writes the int. Never trim,
 *   convert or correct a value.
 */
class PositiveInt {

	/**
	 * Read a positive int from a request value.
	 *
	 * Behavior:
	 * - A string of ASCII digits without a leading zero gives its int, from 1 to PHP_INT_MAX.
	 * - Every other string gives null: a larger number, "0", another way to write a number, such
	 *   as "07", "+7", " 7", "7.0" or "7e0", and a number with text around it.
	 * - A value that is not a string gives null, also an int.
	 *
	 * Typical usage:
	 *   $articleId = PositiveInt::parse($this->app->request->get('id'));
	 *   if ($articleId === null) {
	 *       $this->app->errorHandler->httpError(404, ['reason' => 'article_not_found']);
	 *   }
	 *
	 * @param  mixed  $value  As received, such as a query parameter, a form field or a route capture.
	 * @return int|null  At least 1, or null.
	 */
	public static function parse(mixed $value): ?int {
		// The pattern decides the form. The filter below would also take a sign and whitespace
		// around the number. No int has more than 19 digits, so a longer text is not read to its end.
		if (!\is_string($value) || \preg_match('/^[1-9][0-9]{0,18}$/D', $value) !== 1) {
			return null;
		}

		// The filter decides the range, and it counts in ints. Compared as floats, the nearest
		// numbers above PHP_INT_MAX would equal it.
		return \filter_var($value, \FILTER_VALIDATE_INT, \FILTER_NULL_ON_FAILURE);
	}


}
