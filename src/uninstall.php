<?php

/**
 * @package Spam Judge
 * @author  Bugo
 * @copyright 2026 Bugo
 * @license https://opensource.org/licenses/BSD-3-Clause BSD
 */

if (! defined('SMF')) {
	die('No direct access...');
}

global $modSettings, $smcFunc;

$request = $smcFunc['db_query']('', '
	SELECT id_msg
	FROM {db_prefix}approval_queue
	WHERE id_attach = {int:no_attachment}
	LIMIT 1',
	['no_attachment' => 0],
);

$hasPendingPosts = ! empty($smcFunc['db_fetch_assoc']($request));

$smcFunc['db_free_result']($request);

if ($hasPendingPosts) {
	// Force a database write even if the hook set this flag in memory.
	unset($modSettings['postmod_active']);
	updateSettings(['postmod_active' => 1]);
}

remove_integration_function(
	'integrate_pre_load',
	'Bugo\SpamJudge\Integration::hooks#',
	true,
	'$sourcedir/SpamJudge/Integration.php',
);

// SMF processes manifest removals before executing package scripts.
deltree(parse_path('$sourcedir/SpamJudge'));
deltree(parse_path('$languagedir/SpamJudge'));
