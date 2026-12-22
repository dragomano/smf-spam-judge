<?php

/**
 * @package Spam Judge
 * @author  Bugo
 * @copyright 2026 Bugo
 * @license https://opensource.org/licenses/BSD-3-Clause BSD
 */

namespace Bugo\SpamJudge\Strategy;

// @codeCoverageIgnoreStart
if (! defined('SMF'))
	die('No direct access...');
// @codeCoverageIgnoreEnd

interface StrategyInterface
{
	public function classify(string $content): Result;
}
