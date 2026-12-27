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

/*
 * What the server of the response suite runs before the Kernel, in every request: the class loading,
 * and the output buffers that php.ini settings or extensions can start. Not a suite of its own.
 *
 * Request headers:
 * - X-Test-Below: <text>     Starts an ordinary buffer, as output_buffering in php.ini does, and
 *                            prints the text into it.
 * - X-Test-Buffer: <flags>   Starts a buffer, on top of that one. The flags are a sum of
 *                            PHP_OUTPUT_HANDLER_*, which says what PHP may do with it: empty, flush
 *                            or remove it.
 * - X-Test-Printed: <text>   Printed into the buffer of X-Test-Buffer.
 */

require \dirname(__DIR__) . '/autoload.php';

if (isset($_SERVER['HTTP_X_TEST_BELOW'])) {
	\ob_start();
	echo $_SERVER['HTTP_X_TEST_BELOW'];
}

if (isset($_SERVER['HTTP_X_TEST_BUFFER'])) {
	\ob_start(null, 0, (int)$_SERVER['HTTP_X_TEST_BUFFER']);
	echo $_SERVER['HTTP_X_TEST_PRINTED'] ?? '';
}
