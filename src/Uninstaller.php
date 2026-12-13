<?php

declare(strict_types=1);

namespace IndianOpinion\NewsApiPull;

/**
 * Removes everything the plugin stored, on every site. Posts and post meta
 * are the site's content and are never touched.
 */
final class Uninstaller
{
    public const OPTIONS = [
        Settings::OPTION,
        PullRepository::OPTION,
        Meter::OPTION,
        Lock::OPTION,
        RunLog::OPTION,
        State::OPTION,
        Catalogue::FALLBACK_OPTION,
        SeenStore::DB_VERSION_OPTION,
    ];

    /** Per-user transients written by the admin screen, keyed by user id. */
    public const TRANSIENT_PREFIXES = ['newsapi_pull_form_', 'newsapi_pull_flash_'];

    public static function run(): void
    {
        Plugin::eachSite(true, static function (): void {
            self::site();
        });
        if (function_exists('is_multisite') && is_multisite()) {
            delete_site_option(Meter::OPTION);
        }
    }

    public static function site(): void
    {
        $clock = new SystemClock();
        $pulls = new PullRepository();
        (new Scheduler($pulls, $clock))->clearAll();
        (new SeenStore($clock))->drop();
        delete_transient(Catalogue::TRANSIENT);
        foreach (self::OPTIONS as $option) {
            delete_option($option);
        }
        self::deleteUserTransients();
    }

    /**
     * Deletes the per-user form and flash transients (and their timeouts)
     * from the options table. With a persistent object cache they live in
     * the cache instead and expire on their own within ten minutes.
     */
    private static function deleteUserTransients(): void
    {
        global $wpdb;
        foreach (self::TRANSIENT_PREFIXES as $prefix) {
            foreach (['_transient_', '_transient_timeout_'] as $kind) {
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $wpdb->esc_like($kind . $prefix) . '%'
                ));
            }
        }
    }
}
