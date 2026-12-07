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
 * expires on its own: one entry per task, with when the mute started (in
 * milliseconds) and until when it lasts (in seconds, 0 once lifted).
 */
class SubtaskNotificationsMute
{
    public static function minutes(): int
    {
        return max(1, Typed::int(config('finisterre.subtasks.mute_minutes', 60)));
    }

    public static function mute(int $taskId): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        $until = $now->addMinutes(self::minutes());

        self::store($taskId, $now->getTimestampMs(), $until->getTimestamp());

        return $until;
    }

    /** Lifted, but its start kept for the digests opened before it. */
    public static function unmute(int $taskId): void
    {
        $started = self::entry($taskId)['started'];

        if ($started !== null) {
            self::store($taskId, $started, 0);
        }
    }

    public static function until(int $taskId): ?CarbonImmutable
    {
        $until = self::entry($taskId)['until'];

        return $until > CarbonImmutable::now()->getTimestamp()
            ? CarbonImmutable::createFromTimestamp($until, Typed::string(config('app.timezone', 'UTC')))
            : null;
    }

    public static function isMuted(int $taskId): bool
    {
        return self::entry($taskId)['until'] > CarbonImmutable::now()->getTimestamp();
    }

    /**
     * Whether the task is muted now, or a mute was started after the given
     * moment (in milliseconds), however short it was.
     */
    public static function mutedSince(int $taskId, int $timestampMs): bool
    {
        ['started' => $started, 'until' => $until] = self::entry($taskId);

        return $until > CarbonImmutable::now()->getTimestamp() || ($started !== null && $started >= $timestampMs);
    }

    /**
     * Kept past the mute itself, for as long as a digest opened before it may
     * still be waiting: one is due at most the configured delay after it opened.
     */
    protected static function store(int $taskId, int $started, int $until): void
    {
        $keep = CarbonImmutable::createFromTimestampMs($started)
            ->addMinutes(Typed::int(config('finisterre.subtasks.notification_delay_minutes', 30)) + 30);

        Cache::put(self::key($taskId), ['started' => $started, 'until' => $until], $keep->max(CarbonImmutable::createFromTimestamp($until)));
    }

    /** @return array{started: ?int, until: int} */
    protected static function entry(int $taskId): array
    {
        $entry = Typed::array(Cache::get(self::key($taskId), []));

        return [
            'started' => Typed::nullableInt($entry['started'] ?? null),
            'until'   => Typed::int($entry['until'] ?? 0),
        ];
    }

    protected static function key(int $taskId): string
    {
        return 'finisterre.subtasks.muted.' . $taskId;
    }
}
