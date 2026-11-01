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

// @codeCoverageIgnoreStart
if (! defined('SMF'))
	die('No direct access...');
// @codeCoverageIgnoreEnd

final readonly class Result
{
	public function __construct(
		public string $verdict,
		public array $probabilities,
	) {}
}
