<?php

declare(strict_types=1);

use Testo\Application\Config\ApplicationConfig;
use Testo\Application\Config\FinderConfig;
use Testo\Codecov\CodecovPlugin;
use Testo\Codecov\Config\CoverageLevel;
use Testo\Codecov\Report\CloverReport;

return new ApplicationConfig(
	src: new FinderConfig(
		include: ['src/Sources/SpamJudge'],
		exclude: [
			'src/Sources/SpamJudge/index.php',
			'src/Sources/SpamJudge/Http/index.php',
			'src/Sources/SpamJudge/Strategy/index.php',
		],
	),
	plugins: [
		new CodecovPlugin(
			level: CoverageLevel::Line,
			reports: [
				new CloverReport(__DIR__ . '/coverage/clover.xml', 'SpamJudge'),
			],
		),
	],
);
