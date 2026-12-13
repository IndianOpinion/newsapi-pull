<?php

declare(strict_types=1);

namespace IndianOpinion\NewsApiPull\Tests\Unit;

use IndianOpinion\NewsApiPull\Cli\Command;
use IndianOpinion\NewsApiPull\Tests\TestCase;

/**
 * `run --due` takes no slug and has no dry run: both are refused, never ignored.
 */
final class CliRunFlagsTest extends TestCase
{
    public function testDueWithDryRunIsRefusedAndNothingIsSent(): void
    {
        $this->configure();
        $this->addPull();
        $this->queueArticles([$this->article('https://news.example.com/a')]);
        try {
            (new Command($this->plugin))->run([], ['due' => true, 'dry-run' => true, 'yes' => true]);
            self::fail('Expected an error.');
        } catch (\WpCliError $e) {
            self::assertStringContainsString('--dry-run', $e->getMessage());
        }
        self::assertSame([], \WpStub::$requests);
        self::assertSame([], $this->drafts());
    }

    public function testDueWithSlugIsRefused(): void
    {
        $this->configure();
        $this->addPull();
        try {
            (new Command($this->plugin))->run(['no-such-pull'], ['due' => true]);
            self::fail('Expected an error.');
        } catch (\WpCliError $e) {
            self::assertStringContainsString('slug', $e->getMessage());
        }
        self::assertSame([], \WpStub::$requests);
    }

    public function testDueAloneStillRuns(): void
    {
        $this->configure();
        (new Command($this->plugin))->run([], ['due' => true]);
        self::assertContains('Success: 0 due pulls run.', \WP_CLI::$out);
    }

    public function testQuotaRejectsAnUnknownFormat(): void
    {
        $this->expectException(\WpCliError::class);
        (new Command($this->plugin))->quota([], ['format' => 'bogus']);
    }

    public function testLogRejectsANonNumericLineCount(): void
    {
        $this->expectException(\WpCliError::class);
        (new Command($this->plugin))->log([], ['lines' => 'abc']);
    }

    public function testLogAcceptsTheDefault(): void
    {
        (new Command($this->plugin))->log([], []);
        self::assertSame([[]], \WP_CLI::$items);
    }
}
