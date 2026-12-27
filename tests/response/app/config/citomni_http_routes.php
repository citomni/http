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
 * Routes of the app that the response suite serves.
 */

return [
	'/report.bin' => [
		'controller' => \CitOmni\Http\Tests\Support\OutputController::class,
		'action'     => 'download',
		'methods'    => ['GET'],
	],
	'/buffers.txt' => [
		'controller' => \CitOmni\Http\Tests\Support\OutputController::class,
		'action'     => 'buffers',
		'methods'    => ['GET'],
	],
];
