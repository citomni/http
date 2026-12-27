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

namespace CitOmni\Http\Tests\Support;

use CitOmni\Kernel\Controller\BaseController;

/**
 * OutputController: HTTP adapter whose actions print something before the response service answers.
 *
 * Lets a suite see, through the real Kernel and Router, what of the printed text reaches the client.
 * What must reach it is for the suite to say.
 *
 * Rules:
 * - Print PRINTED before every call of the response service.
 */
class OutputController extends BaseController {

	/** What every action prints first. */
	public const string PRINTED = 'Printed by the action.';

	/** File name that download() suggests to the client; it needs both names of Content-Disposition. */
	public const string DOWNLOAD_NAME = 'Årsrapport 2026.bin';


	/**
	 * Run setup and guards that every action needs.
	 *
	 * @return void
	 * @see \CitOmni\Kernel\Controller\BaseController::__construct()  Calls it before every action.
	 */
	protected function init(): void {
	}


	/**
	 * Send var/report.bin of the app as a download.
	 *
	 * @return never
	 */
	public function download(): never {
		echo self::PRINTED;

		$this->app->response->download(\CITOMNI_APP_PATH . '/var/report.bin', self::DOWNLOAD_NAME);
	}


	/**
	 * Discard what is printed, also into a second buffer, and answer with the number of buffers left.
	 *
	 * @return never
	 */
	public function buffers(): never {
		echo self::PRINTED;
		\ob_start();
		echo self::PRINTED;

		$this->app->response->discardOutput();
		$this->app->response->text((string)\ob_get_level());
	}


}
