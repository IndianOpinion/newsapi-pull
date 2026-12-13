<?php

declare(strict_types=1);

namespace IndianOpinion\NewsApiPull\Tests\Unit;

use IndianOpinion\NewsApiPull\Admin\AdminPage;
use IndianOpinion\NewsApiPull\Scheduler;
use IndianOpinion\NewsApiPull\Tests\TestCase;

/**
 * A pull's author is deleted: no draft is ever written for the missing user.
 */
final class DeletedAuthorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \WpStub::$userCaps[5] = ['edit_posts'];
        \WpStub::$userCaps[2] = ['edit_posts'];
        $this->configure();
        $this->plugin->register();
        $this->addPull(['author' => 5]);
    }

    private function deleteUser(int $id, ?int $reassign): void
    {
        unset(\WpStub::$userCaps[$id]);
        do_action('deleted_user', $id, $reassign);
    }

    public function testAScheduledRunAfterDeletionWithoutReassignmentWritesNoDraft(): void
    {
        $this->deleteUser(5, null);
        $this->queueArticles([$this->article('https://example.com/a')]);
        do_action(Scheduler::HOOK, 'top');
        self::assertSame([], $this->drafts());
        self::assertSame([], \WpStub::$requests);
        self::assertSame('pull_invalid', $this->plugin->log->all('top', 1)[0]['reason'] ?? '');
        $notices = array_column((new AdminPage($this->plugin))->noticeList(), 1);
        self::assertContains('Pull "top" cannot run: The author must be a user who can edit posts. Edit and save it.', $notices);
    }

    public function testDeletionWithReassignmentMovesThePullToTheNewUser(): void
    {
        $this->deleteUser(5, 2);
        self::assertSame(2, $this->plugin->pulls->get('top')?->author);
        $this->queueArticles([$this->article('https://example.com/a')]);
        do_action(Scheduler::HOOK, 'top');
        $drafts = $this->drafts();
        self::assertCount(1, $drafts);
        self::assertSame(2, $drafts[0]['post_author']);
    }

    public function testOtherPullsAreUntouched(): void
    {
        $this->addPull(['slug' => 'other', 'author' => 1]);
        $this->deleteUser(5, 2);
        self::assertSame(1, $this->plugin->pulls->get('other')?->author);
    }
}
