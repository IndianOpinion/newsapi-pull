<?php

declare(strict_types=1);

namespace IndianOpinion\NewsApiPull\Tests\Unit;

use IndianOpinion\NewsApiPull\Admin\AdminPage;
use IndianOpinion\NewsApiPull\Tests\TestCase;
use IndianOpinion\NewsApiPull\Uninstaller;

/**
 * Admin notices can be dismissed per user; the plugin's own screen still
 * shows them, and a changed notice shows again.
 */
final class NoticeDismissTest extends TestCase
{
    private const PLAN_TEXT = 'Choose your plan (developer or paid). No pull runs until you do.';

    private function html(): string
    {
        ob_start();
        (new AdminPage($this->plugin))->notices();
        return (string) ob_get_clean();
    }

    private function dismissPlanNotice(): bool
    {
        return (new AdminPage($this->plugin))->dismiss([
            'notice' => AdminPage::noticeKey('warning', self::PLAN_TEXT),
            '_wpnonce' => wp_create_nonce('newsapi_pull_dismiss_notice'),
        ]);
    }

    protected function tearDown(): void
    {
        unset($_GET['page']);
        parent::tearDown();
    }

    public function testTheNoticeCarriesADismissLink(): void
    {
        $html = $this->html();
        self::assertStringContainsString(self::PLAN_TEXT, $html);
        self::assertStringContainsString('action=newsapi_pull_dismiss_notice', $html);
        self::assertStringContainsString('Dismiss</a>', $html);
    }

    public function testDismissedForThisUserOnlyAndAcrossReloads(): void
    {
        self::assertTrue($this->dismissPlanNotice());
        self::assertStringNotContainsString(self::PLAN_TEXT, $this->html());
        self::assertStringNotContainsString(self::PLAN_TEXT, $this->html());

        \WpStub::$userId = 2;
        self::assertStringContainsString(self::PLAN_TEXT, $this->html());
    }

    public function testThePluginScreenStillShowsADismissedNotice(): void
    {
        $this->dismissPlanNotice();
        $_GET['page'] = 'newsapi-pull';
        self::assertStringContainsString(self::PLAN_TEXT, $this->html());
    }

    public function testANewNoticeIsNotHiddenByAnOldDismissal(): void
    {
        $this->dismissPlanNotice();
        $this->configure('developer', 'production');
        self::assertStringContainsString('The developer (free) plan is for development and testing only.', $this->html());
    }

    public function testDismissNeedsTheCapabilityAndANonce(): void
    {
        $page = new AdminPage($this->plugin);
        $key = AdminPage::noticeKey('warning', self::PLAN_TEXT);
        self::assertFalse($page->dismiss(['notice' => $key, '_wpnonce' => 'bad']));
        self::assertFalse($page->dismiss(['notice' => '../../x', '_wpnonce' => wp_create_nonce('newsapi_pull_dismiss_notice')]));
        \WpStub::$caps = ['read'];
        self::assertFalse($page->dismiss(['notice' => $key, '_wpnonce' => wp_create_nonce('newsapi_pull_dismiss_notice')]));
        self::assertSame([], \WpStub::$userMeta);
    }

    public function testUninstallRemovesTheDismissals(): void
    {
        $this->dismissPlanNotice();
        \WpStub::$userId = 2;
        $this->dismissPlanNotice();
        Uninstaller::run();
        self::assertSame([[], []], array_values(\WpStub::$userMeta));
    }
}
