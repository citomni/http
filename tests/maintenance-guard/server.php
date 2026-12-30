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

/*
 * What the servers of the maintenance-guard suite run before the Kernel, in every request: the class
 * loading, and where the app is mounted and who asks, which the web server and the entry point of an
 * app decide. Not a suite of its own.
 *
 * Request headers:
 * - X-Test-Root: <url>      CITOMNI_PUBLIC_ROOT_URL, which the entry point of an app may define;
 *                           default https://example.test.
 * - X-Test-Script: <path>   SCRIPT_NAME as a front controller sees it; default /index.php. The
 *                           built-in server reports the request path for some requests.
 * - X-Test-Address: <ip>    REMOTE_ADDR; default 198.51.100.9. Every request comes from 127.0.0.1.
 */

require \dirname(__DIR__) . '/autoload.php';

\define('CITOMNI_PUBLIC_ROOT_URL', $_SERVER['HTTP_X_TEST_ROOT'] ?? 'https://example.test');
$_SERVER['SCRIPT_NAME'] = $_SERVER['HTTP_X_TEST_SCRIPT'] ?? '/index.php';
$_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_TEST_ADDRESS'] ?? '198.51.100.9';
