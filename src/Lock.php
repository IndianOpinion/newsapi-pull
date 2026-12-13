<?php

declare(strict_types=1);

namespace IndianOpinion\NewsApiPull;

/**
 * One run at a time per site. The lock is a row in the options table, not a
 * transient, because some object caches make transients unreliable. Its
 * value is `<expiry>:<token>`, where the token is unique to the holder.
 *
 * Every step is one atomic statement on the unique option name:
 * - a fresh take is `INSERT IGNORE` and wins only when it inserted a row;
 * - an expired lock is taken over by an `UPDATE` that matches the exact
 *   expired value it read, so of several takers only one wins;
 * - release deletes the row only while it still holds this holder's value,
 *   so a holder whose lock was taken over cannot free the new holder's lock.
 *
 * `add_option()` is not used: it checks and then upserts, so two racing
 * callers could both be told they won.
 */
final class Lock
{
    public const OPTION = 'newsapi_pull_lock';

    /** The value this instance wrote, or '' when it holds nothing. */
    private string $value = '';

    public function __construct(private readonly Clock $clock)
    {
    }

    public function ttl(): int
    {
        $ttl = apply_filters('newsapi_pull_lock_ttl', 600);
        return min(3600, max(60, is_numeric($ttl) ? (int) $ttl : 600));
    }

    public function acquire(): bool
    {
        global $wpdb;
        $value = ($this->clock->now() + $this->ttl()) . ':' . bin2hex(random_bytes(8));
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::OPTION,
            $value
        ));
        if ($inserted === 1) {
            return $this->took($value);
        }
        $current = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::OPTION
        ));
        if ($current === null) {
            // Released between the two statements; let the next run take it.
            return false;
        }
        if (self::expiry($current) > $this->clock->now()) {
            return false;
        }
        // Expired: take it over only if nobody changed it since we read it.
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $value,
            self::OPTION,
            $current
        ));
        return $updated === 1 ? $this->took($value) : false;
    }

    public function release(): void
    {
        if ($this->value === '') {
            return;
        }
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            self::OPTION,
            $this->value
        ));
        $this->value = '';
        wp_cache_delete(self::OPTION, 'options');
    }

    /** Clears the lock whoever holds it (deactivation). */
    public static function clear(): void
    {
        delete_option(self::OPTION);
    }

    /**
     * The expiry time in a stored value. A bare number (the format before
     * the token was added) is read as the expiry.
     */
    public static function expiry(string $value): int
    {
        $head = explode(':', $value, 2)[0];
        return ctype_digit($head) ? (int) $head : 0;
    }

    private function took(string $value): bool
    {
        $this->value = $value;
        wp_cache_delete(self::OPTION, 'options');
        return true;
    }
}
