<?php

declare(strict_types=1);

namespace Tests;

use Bugo\SpamJudge\ApiType;
use Bugo\SpamJudge\Integration;
use RuntimeException;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Test;

#[Test]
#[Covers(Integration::class)]
#[Covers(ApiType::class)]
final class AdminTest
{
    public function settingsReturnsConfigurationAndUsesDefaultModel(): void
    {
        Environment::reset();

        $GLOBALS['sourcedir']  = sys_get_temp_dir();
        $GLOBALS['context']    = [];
        $GLOBALS['txt']       += ['settings' => 'Settings'];
        $GLOBALS['scripturl']  = 'https://example.test/index.php';

        $config = (new Integration())->settings(true);

        Assert::same($GLOBALS['modSettings']['spam_judge_model'], 'jev-latest');
        Assert::same($GLOBALS['modSettings']['spam_judge_spam_threshold'], 0.95);
        Assert::same($config, [
            ['check', 'spam_judge_enabled'],
            ['select', 'spam_judge_api_type', ApiType::options()],
            ['text', 'spam_judge_gateway_url', 60],
            ['text', 'spam_judge_api_key', 60],
            ['text', 'spam_judge_model', 60],
            ['float', 'spam_judge_spam_threshold', 'step' => 0.01, 'max' => 1],
            ['check', 'spam_judge_check_first_post'],
            ['int', 'spam_judge_post_threshold'],
            ['select', 'spam_judge_restricted_group', [0 => 'None']],
        ]);
    }

    public function settingsPreparesContextWhenNotSaving(): void
    {
        Environment::reset();

        $GLOBALS['sourcedir']  = sys_get_temp_dir();
        $GLOBALS['context']    = [];
        $GLOBALS['txt']       += ['settings' => 'Settings'];
        $GLOBALS['scripturl']  = 'https://example.test/index.php';

        (new Integration())->settings();

        Assert::same($GLOBALS['context']['page_title'], 'Spam Judge');
        Assert::same($GLOBALS['txt']['spam_judge_enabled'], 'Enable Spam Judge');
        Assert::same($GLOBALS['context']['settings_title'], 'Settings');
        Assert::same($GLOBALS['context']['post_url'], 'https://example.test/index.php?action=admin;area=spamjudge;save;sa=settings');
        Assert::notBlank($GLOBALS['spam_judge_prepared_settings']);
    }

    public function mainUsesLogsSubActionAndBuildsAdminContext(): void
    {
        Environment::reset();

        $GLOBALS['sourcedir'] = sys_get_temp_dir();

        file_put_contents($GLOBALS['sourcedir'] . '/Subs-List.php', '<?php');

        $GLOBALS['context']  = ['admin_menu_name' => 'admin'];
        $GLOBALS['txt']     += [
            'spam_judge_settings_description' => 'Settings description',
            'spam_judge_logs_description'     => 'Logs description for %s',
        ];

        $_REQUEST = ['sa' => 'logs'];

        (new Integration())->main();

        Assert::same($GLOBALS['context']['admin']['tab_data']['title'], 'Spam Judge');
        Assert::same($GLOBALS['context']['admin']['tab_data']['tabs']['logs']['description'], 'Logs description for Spam Judge');
        Assert::same($GLOBALS['context']['sub_template'], 'show_list');
        Assert::same($GLOBALS['context']['default_list'], 'spam_judge_logs_list');
        Assert::notBlank($GLOBALS['spam_judge_general_settings']);
    }

    public function listMethodsReadRowsAndCountFromDatabase(): void
    {
        Environment::reset();
        $GLOBALS['spam_judge_db_rows'] = [['id_log' => 1], ['id_log' => 2], null];

        $judge = new Integration();
        Assert::same($judge->listGetLogs(0, 20, 'log_time DESC'), [['id_log' => 1], ['id_log' => 2]]);

        $GLOBALS['spam_judge_db_rows'] = [['total' => 3]];
        Assert::same($judge->listGetCount(), 3);

        Assert::count($GLOBALS['spam_judge_db_frees'], 2);
    }

    public function adminAreasRegistersSpamJudgeSection(): void
    {
        Environment::reset();

        $GLOBALS['sourcedir'] = sys_get_temp_dir();

        file_put_contents($GLOBALS['sourcedir'] . '/ManageSettings.php', '<?php');

        $GLOBALS['txt'] += ['settings' => 'Settings'];

        $admin_areas = ['config' => ['areas' => []]];
        (new Integration())->adminAreas($admin_areas);

        Assert::same($admin_areas['config']['areas']['spamjudge']['label'], 'Spam Judge');
        Assert::same($admin_areas['config']['areas']['spamjudge']['icon'], 'security');
        Assert::same($admin_areas['config']['areas']['spamjudge']['subsections']['logs'], ['Logs']);
        Assert::same($admin_areas['config']['areas']['spamjudge']['subsections']['settings'], ['Settings']);
        Assert::same(is_callable($admin_areas['config']['areas']['spamjudge']['function']), true);
        Assert::same($GLOBALS['spam_judge_languages'], ['SpamJudge/']);
    }

    public function mainFallsBackToSettingsSubAction(): void
    {
        Environment::reset();

        $GLOBALS['sourcedir']  = sys_get_temp_dir();
        $GLOBALS['context']    = ['admin_menu_name' => 'admin'];
        $GLOBALS['txt']       += [
            'settings'                        => 'Settings',
            'spam_judge_settings_description' => 'Settings description',
            'spam_judge_logs_description'     => 'Logs description',
        ];

        $GLOBALS['scripturl'] = 'https://example.test/index.php';

        $_REQUEST = ['sa' => 'settings'];

        (new Integration())->main();

        Assert::notBlank($GLOBALS['spam_judge_prepared_settings']);
    }

    public function settingsSavesAndRedirectsWhenRequested(): void
    {
        Environment::reset();

        $GLOBALS['sourcedir']  = sys_get_temp_dir();
        $GLOBALS['context']    = [];
        $GLOBALS['txt']       += ['settings' => 'Settings'];
        $GLOBALS['scripturl']  = 'https://example.test/index.php';

        $_GET = ['save' => ''];

        $redirected = false;

        try {
            (new Integration())->settings();
        } catch (RuntimeException $exception) {
            $redirected = true;
            Assert::same($exception->getMessage(), 'redirect:action=admin;area=spamjudge;sa=settings');
        }

        Assert::same($redirected, true);
        Assert::same($GLOBALS['spam_judge_check_session'], true);
        Assert::notBlank($GLOBALS['spam_judge_saved_settings']);
    }

    public function settingsListsRestrictableMemberGroups(): void
    {
        Environment::reset();

        $GLOBALS['sourcedir']           = sys_get_temp_dir();
        $GLOBALS['context']             = [];
        $GLOBALS['txt']                += ['settings' => 'Settings'];
        $GLOBALS['scripturl']           = 'https://example.test/index.php';
        $GLOBALS['spam_judge_db_rows']  = [['id_group' => 7, 'group_name' => 'Restricted']];

        $config = (new Integration())->settings(true);

        Assert::same($config[8][2], [0 => 'None', 7 => 'Restricted']);

        $query = $GLOBALS['spam_judge_queries'][0];

        Assert::same(str_contains($query['query'], 'min_posts = {int:min_posts}'), true);
        Assert::same(str_contains($query['query'], 'id_group NOT IN ({array_int:excluded_groups})'), true);
        Assert::same($query['params'], ['min_posts' => -1, 'excluded_groups' => [1, 2, 3]]);
    }

    public function settingsDefaultModelFollowsApiType(): void
    {
        Environment::reset();

        $GLOBALS['sourcedir']    = sys_get_temp_dir();
        $GLOBALS['context']      = [];
        $GLOBALS['txt']         += ['settings' => 'Settings'];
        $GLOBALS['scripturl']    = 'https://example.test/index.php';
        $GLOBALS['modSettings']  = ['spam_judge_api_type' => 'openai'];

        $config = (new Integration())->settings(true);

        Assert::same($GLOBALS['modSettings']['spam_judge_model'], 'gpt-6-luna');
        Assert::same($config[1][2]['system_one'], 'TypeSafe System One');
        Assert::same($config[1][2]['openai'], 'OpenAI Decisions');
    }

    public function buildsLogsListConfig(): void
    {
        Environment::reset();
        $GLOBALS['sourcedir'] = sys_get_temp_dir();

        file_put_contents($GLOBALS['sourcedir'] . '/Subs-List.php', '<?php');

        $GLOBALS['context']   = [];
        $GLOBALS['scripturl'] = 'https://example.test/index.php';

        (new Integration())->logs();

        $list = $GLOBALS['spam_judge_list'];

        Assert::same($list['id'], 'spam_judge_logs_list');
        Assert::same($list['title'], 'Logs');
        Assert::same($list['no_items_label'], 'No items');
        Assert::same($list['items_per_page'], 20);
        Assert::same($list['base_href'], 'https://example.test/index.php?action=admin;area=spamjudge;sa=logs');
        Assert::same($list['default_sort_col'], 'time');
        Assert::same(array_keys($list['columns']), ['time', 'type', 'member', 'verdict', 'action']);
        $renderType = $list['columns']['type']['data']['function'];
        Assert::same($renderType(['action_type' => 'post']), 'Message');
        Assert::same($renderType(['action_type' => 'registration']), 'Registration');
        Assert::same($renderType(['action_type' => '<legacy>']), '&lt;legacy&gt;');
        Assert::same(is_callable($list['columns']['member']['data']['function']), true);
        Assert::same(is_callable($list['get_items']['function']), true);
        Assert::same(is_callable($list['get_count']['function']), true);
    }
}
