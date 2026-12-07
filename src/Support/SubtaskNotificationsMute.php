<?php

namespace Arzcode\Finisterre\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * A short pause on a task's checklist notifications, for whoever is about to
 * rework the checklist and does not want the assignee to hear about it.
 *
 * While it lasts no window opens, and a digest whose window was open when it
 * started is dropped, even when it runs after the mute has been lifted or has
 * run out, so nothing done during the pause is reported: the next edit after
 * it opens a window from the checklist as it stands then.
 *
 * Kept in the cache rather than a column, so it needs no migration and simply
 * expires on its own.
 */
class SubtaskNotificationsMute
{
    public static function minutes(): int
    {
        return max(1, Typed::int(config('finisterre.subtasks.mute_minutes', 60)));
    }

    public static function mute(int $taskId): CarbonImmutable
    {
        $until = CarbonImmutable::now()->addMinutes(self::minutes());

        Cache::put(self::key($taskId), $until->getTimestamp(), $until);

        // Kept past the mute itself, for as long as a digest opened before it may
        // still be waiting: one is due at most the configured delay after it opened.
        Cache::put(
            self::startedKey($taskId),
            CarbonImmutable::now()->getTimestampMs(),
            $until->max(CarbonImmutable::now()->addMinutes(Typed::int(config('finisterre.subtasks.notification_delay_minutes', 30)) + 30))
        );

        return $until;
    }

    /**
     * Whether the task is muted now, or a mute was started after the given
     * moment (in milliseconds), however short it was.
     */
    public static function mutedSince(int $taskId, int $timestampMs): bool
    {
        if (self::isMuted($taskId)) {
            return true;
        }

        $startedAt = Cache::get(self::startedKey($taskId));

        return is_numeric($startedAt) && (int)$startedAt >= $timestampMs;
    }

    public static function unmute(int $taskId): void
    {
        Cache::forget(self::key($taskId));
    }

    public static function until(int $taskId): ?CarbonImmutable
    {
        $timestamp = Cache::get(self::key($taskId));

        if (! is_numeric($timestamp) || (int)$timestamp <= CarbonImmutable::now()->getTimestamp()) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp((int)$timestamp, Typed::string(config('app.timezone', 'UTC')));
    }

    public static function isMuted(int $taskId): bool
    {
        return self::until($taskId) instanceof CarbonImmutable;
    }

    protected static function key(int $taskId): string
    {
        return 'finisterre.subtasks.muted.' . $taskId;
    }

    protected static function startedKey(int $taskId): string
    {
        return 'finisterre.subtasks.mute_started.' . $taskId;
    }
}
