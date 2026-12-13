<?php

declare(strict_types=1);

namespace IndianOpinion\NewsApiPull\Tests\Unit;

use IndianOpinion\NewsApiPull\Admin\AdminPage;
use IndianOpinion\NewsApiPull\Tests\TestCase;

/**
 * A refused save_pull (capability or nonce) stores no form; a valid request
 * that fails validation does, so the editor can show it again.
 */
final class FormTransientTest extends TestCase
{
    /**
     * @param array<string, mixed> $post
     */
    private function submit(array $post): array
    {
        $page = new AdminPage($this->plugin);
        return $page->remember('save_pull', $post, $page->handle('save_pull', $post));
    }

    public function testRefusedWithoutCapabilityStoresNoForm(): void
    {
        $this->configure();
        \WpStub::$caps = ['read'];
        \WpStub::$userId = 3;
        $args = $this->submit(['slug' => 'planted', 'q' => 'PLANT', '_wpnonce' => wp_create_nonce('newsapi_pull_save_pull')]);
        self::assertFalse(get_transient('newsapi_pull_form_3'));
        self::assertSame([], $args);
    }

    public function testRefusedWithABadNonceStoresNoForm(): void
    {
        $this->configure();
        $args = $this->submit(['slug' => 'planted', 'q' => 'PLANT', '_wpnonce' => 'badnonce123']);
        self::assertFalse(get_transient('newsapi_pull_form_1'));
        self::assertSame([], $args);
    }

    public function testValidationFailureKeepsTheFormWithoutTheNonce(): void
    {
        $this->configure();
        $args = $this->submit(['slug' => 'short', 'endpoint' => 'headlines', 'country' => 'us', 'interval' => '5', '_wpnonce' => wp_create_nonce('newsapi_pull_save_pull')]);
        $form = get_transient('newsapi_pull_form_1');
        self::assertIsArray($form);
        self::assertSame('5', $form['interval']);
        self::assertArrayNotHasKey('_wpnonce', $form);
        self::assertSame(['view' => 'edit', 'pull' => 'short'], $args);
    }
}
