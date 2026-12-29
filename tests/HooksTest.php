<?php

declare(strict_types=1);

namespace Tests;

use Bugo\SpamJudge\Integration;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataSet;
use Testo\Test;

#[Test]
#[Covers(Integration::class)]
final class HooksTest
{
    public function registersHooks(): void
    {
        Environment::reset();

        (new Integration())->hooks();

        Assert::same($GLOBALS['spam_judge_hooks'], [
            ['integrate_autoload', Integration::class . '::autoload#', false],
            ['integrate_post_register', Integration::class . '::onRegister#', false],
            ['integrate_create_post', Integration::class . '::onPost#', false],
            ['integrate_admin_areas', Integration::class . '::adminAreas#', false],
        ]);
    }

    public function keepsTheQueueAvailableWithoutApplyingPremoderationPermissionsToNewPosts(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = [
            'postmod_active'              => false,
            'spam_judge_enabled'          => 1,
            'spam_judge_check_first_post' => 1,
        ];

        $GLOBALS['user_info']['permissions'] = ['post_new', 'post_unapproved_topics', 'approve_posts'];

        $integration = new Integration();
        $integration->hooks();
        $integration->preparePosting();

        Assert::same($GLOBALS['modSettings']['postmod_active'], true);
        Assert::same($GLOBALS['spam_judge_queries'], []);
        Assert::same(array_values($GLOBALS['user_info']['permissions']), ['post_new', 'approve_posts']);
        Assert::same($_REQUEST['approve'], 1);
        Assert::same(array_slice($GLOBALS['spam_judge_hooks'], 0, 4), [
            ['integrate_warn_permissions', Integration::class . '::markWarningModeration#', false],
            ['integrate_post_start', Integration::class . '::preparePosting#', false],
            ['integrate_post2_start', Integration::class . '::preparePosting#', false],
            ['integrate_manage_permissions', Integration::class . '::showSavedModerationSetting#', false],
        ]);
    }

    public function preservesPremoderationAssignedBySmfForWarnings(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = [
            'postmod_active'              => false,
            'spam_judge_enabled'          => 1,
            'spam_judge_check_first_post' => 1,
        ];

        $permissions = [
            'post_unapproved_topics',
            'post_unapproved_replies_own',
            'post_unapproved_replies_any',
            'post_unapproved_attachments',
        ];

        $GLOBALS['user_info']['permissions'] = $permissions;

        $integration = new Integration();
        $integration->hooks();
        $integration->markWarningModeration();
        $integration->preparePosting();

        Assert::same($GLOBALS['user_info']['permissions'], $permissions);
        Assert::same($_REQUEST, []);
    }

    public function leavesPostingRulesIntactWhenSmfModerationIsEnabled(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['postmod_active'] = true;

        $permissions = ['post_unapproved_topics', 'approve_posts'];

        $GLOBALS['user_info']['permissions'] = $permissions;

        $_REQUEST = ['approve' => 0];

        $integration = new Integration();
        $integration->hooks();
        $integration->preparePosting();

        Assert::same($GLOBALS['user_info']['permissions'], $permissions);
        Assert::same($_REQUEST, ['approve' => 0]);
    }

    #[DataSet([false, 'postmod', true, false], 'show the saved setting to permission managers')]
    #[DataSet([false, 'postmod', false, true], 'keep moderation active without permission')]
    #[DataSet([false, 'index', true, true], 'keep moderation active on other screens')]
    #[DataSet([true, 'postmod', true, true], 'preserve enabled SMF moderation')]
    public function showsSavedModerationSettingOnThePermissionsScreen(
        bool $savedModeration,
        string $action,
        bool $canManagePermissions,
        bool $expectedModeration,
    ): void {
        Environment::reset();

        $GLOBALS['modSettings'] = [
            'postmod_active'              => $savedModeration,
            'spam_judge_enabled'          => 1,
            'spam_judge_check_first_post' => 1,
        ];

        $GLOBALS['user_info']['permissions'] = $canManagePermissions ? ['manage_permissions'] : [];

        $_REQUEST = ['sa' => $action];

        $integration = new Integration();
        $integration->hooks();

        Assert::same($GLOBALS['modSettings']['postmod_active'], true);

        $integration->showSavedModerationSetting();

        Assert::same($GLOBALS['modSettings']['postmod_active'], $expectedModeration);
    }

    public function keepsAlreadyHeldPostsHiddenAfterDisablingTheSpamCheck(): void
    {
        Environment::reset();

        $GLOBALS['modSettings']['postmod_active'] = false;
        $GLOBALS['spam_judge_db_rows'] = [['id_msg' => 99]];

        (new Integration())->hooks();

        Assert::same($GLOBALS['modSettings']['postmod_active'], true);
        Assert::same($GLOBALS['spam_judge_db_frees'], [true]);
    }

    public function registersClassMapForAutoload(): void
    {
        Environment::reset();

        $classMap = [];
        (new Integration())->autoload($classMap);

        Assert::same($classMap, ['Bugo\\SpamJudge\\' => 'SpamJudge/']);
    }

    public function skipsRegistrationWhenDisabled(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = ['spam_judge_enabled' => 0];

        (new Integration())->onRegister(['username' => 'bot', 'email' => 'bot@example.com'], [], 42);

        Assert::same($GLOBALS['spam_judge_inserts'], []);
        Assert::same($GLOBALS['spam_judge_errors'], []);
    }

    public function skipsRegistrationForModerators(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = ['spam_judge_enabled' => 1];
        $GLOBALS['user_info']   = ['is_mod' => true];

        (new Integration())->onRegister(['username' => 'bot', 'email' => 'bot@example.com'], [], 42);

        Assert::same($GLOBALS['spam_judge_inserts'], []);
    }

    public function skipsEmptyRegistrationData(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = ['spam_judge_enabled' => 1];

        (new Integration())->onRegister([], [], 42);

        Assert::same($GLOBALS['spam_judge_inserts'], []);
    }

    public function skipsPostsAndRegistrationsForGlobalModeratorsOutsideTheirBoards(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = [
            'spam_judge_enabled'          => 1,
            'spam_judge_check_first_post' => 1,
            'spam_judge_post_threshold'   => 1,
        ];

        $GLOBALS['user_info'] = [
            'groups'   => [0, 2],
            'is_admin' => false,
            'is_mod'   => false,
            'posts'    => 0,
        ];

        (new Integration())->onRegister(['username' => 'new-member'], [], 42);

        $this->checkPost('message');

        Assert::same($GLOBALS['spam_judge_languages'], []);
        Assert::same($GLOBALS['spam_judge_errors'], []);
        Assert::same($GLOBALS['spam_judge_inserts'], []);
    }

    public function skipsRegistrationWithoutMemberID(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = ['spam_judge_enabled' => 1];

        (new Integration())->onRegister(['username' => 'bot', 'email' => 'bot@example.com'], [], 0);

        Assert::same($GLOBALS['spam_judge_inserts'], []);
        Assert::same($GLOBALS['spam_judge_errors'], []);
    }

    public function skipsPostWhenFirstPostCheckDisabled(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = ['spam_judge_enabled' => 1];

        $this->checkPost('message');

        Assert::same($GLOBALS['spam_judge_inserts'], []);
        Assert::same($GLOBALS['spam_judge_errors'], []);
    }

    public function skipsPostWithEmptyContent(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = [
            'spam_judge_enabled'          => 1,
            'spam_judge_check_first_post' => 1,
            'spam_judge_post_threshold'   => 1,
        ];

        $GLOBALS['user_info'] = ['posts' => 0];

        $this->checkPost('');

        Assert::same($GLOBALS['spam_judge_inserts'], []);
        Assert::same($GLOBALS['spam_judge_errors'], []);
    }

    public function skipsPostWhenClassificationFails(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = [
            'spam_judge_enabled'          => 1,
            'spam_judge_check_first_post' => 1,
            'spam_judge_post_threshold'   => 1,
        ];

        $GLOBALS['user_info'] = ['posts' => 0];

        $this->checkPost('message');

        Assert::same($GLOBALS['spam_judge_inserts'], []);
        Assert::count($GLOBALS['spam_judge_errors'], 1);
    }

    public function skipsPostWhenMemberIsPastThreshold(): void
    {
        Environment::reset();

        $GLOBALS['modSettings'] = [
            'spam_judge_enabled'          => 1,
            'spam_judge_check_first_post' => 1,
            'spam_judge_post_threshold'   => 3,
        ];

        $GLOBALS['user_info'] = ['posts' => 4];

        $this->checkPost('message');

        Assert::same($GLOBALS['spam_judge_inserts'], []);
    }

    public function skipsEmptyRegistrationEvenWhenGatewayWouldClassify(): void
    {
        Environment::reset();

        [$process, $url] = Environment::startGateway('spam');

        $GLOBALS['modSettings'] = [
            'spam_judge_enabled'        => 1,
            'spam_judge_gateway_url'    => $url,
            'spam_judge_api_key'        => 'secret',
            'spam_judge_spam_threshold' => 0.95,
        ];

        (new Integration())->onRegister([], [], 42);

        Environment::stopGateway($process);

        Assert::same($GLOBALS['spam_judge_inserts'], []);
        Assert::same($GLOBALS['spam_judge_errors'], []);
    }

    public function skipsPostPastThresholdEvenWhenGatewayWouldClassify(): void
    {
        Environment::reset();

        [$process, $url] = Environment::startGateway('spam');

        $GLOBALS['modSettings'] = [
            'spam_judge_enabled'          => 1,
            'spam_judge_check_first_post' => 1,
            'spam_judge_post_threshold'   => 3,
            'spam_judge_gateway_url'      => $url,
            'spam_judge_api_key'          => 'secret',
        ];

        $GLOBALS['user_info'] = ['posts' => 4];

        $this->checkPost('message');

        Environment::stopGateway($process);

        Assert::same($GLOBALS['spam_judge_inserts'], []);
    }

    private function checkPost(string $body): void
    {
        $msgOptions        = ['body' => $body, 'approved' => 1];
        $messageParameters = [$body, 1];

        (new Integration())->onPost($msgOptions, [], ['id' => 42], ['body' => 'string', 'approved' => 'int'], $messageParameters);
    }
}
