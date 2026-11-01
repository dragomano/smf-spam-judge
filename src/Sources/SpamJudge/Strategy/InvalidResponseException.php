<?php

/**
 * @package Spam Judge
 * @author  Bugo
 * @copyright 2026 Bugo
 * @license https://opensource.org/licenses/BSD-3-Clause BSD
 *
 * @version 0.2
 */

namespace Bugo\SpamJudge\Strategy;

use RuntimeException;

// @codeCoverageIgnoreStart
if (! defined('SMF'))
	die('No direct access...');
// @codeCoverageIgnoreEnd

class InvalidResponseException extends RuntimeException
{
}
