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

/*
 * Class loading for the suites that run on the real classes of citomni/kernel, and for the apps that
 * they serve. Not a suite of its own.
 *
 * tests/support/cases.php requires this file. A served app runs in PHP's built-in web server, which
 * inherits CITOMNI_TEST_VENDOR from the suite, and requires it too.
 *
 * Notes:
 * - Never load it in one process with tests/support/doubles.php or tests/bootstrap.php, whose doubles
 *   have the names of classes of citomni/kernel.
 */

\spl_autoload_register(static function (string $class): void {
	static $roots = null;
	if ($roots === null) {
		// Longest prefix first: CitOmni\Http\Tests\ is also under CitOmni\Http\. The folder of the
		// test classes is lowercase, unlike the last part of their namespace.
		$roots = [
			'CitOmni\\Http\\Tests\\Support\\' => __DIR__ . '/support/',
			'CitOmni\\Http\\'                 => __DIR__ . '/../src/',
		];

		// Other packages load only from CITOMNI_TEST_VENDOR, which holds them as <vendor>/<name>.
		$vendor = (string)\getenv('CITOMNI_TEST_VENDOR');
		if ($vendor !== '') {
			$roots += [
				'CitOmni\\Kernel\\'  => $vendor . '/citomni/kernel/src/',
				'CitOmni\\Testing\\' => $vendor . '/citomni/testing/src/',
			];
		}
	}

	foreach ($roots as $prefix => $dir) {
		if (\str_starts_with($class, $prefix)) {
			$file = $dir . \str_replace('\\', '/', \substr($class, \strlen($prefix))) . '.php';
			if (\is_file($file)) {
				require $file;
			}
			return;
		}
	}
});
