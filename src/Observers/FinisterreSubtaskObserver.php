<?php

namespace Arzcode\Finisterre\Observers;

use Arzcode\Finisterre\Jobs\SendSubtaskChangesNotification;
use Arzcode\Finisterre\Models\FinisterreSubtask;
use Arzcode\Finisterre\Support\PendingTaskNotifications;
use Arzcode\Finisterre\Support\SubtaskNotificationsMute;
use Arzcode\Finisterre\Support\Typed;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Opens a notification window when somebody other than the assignee edits a
 * task's checklist.
 *
 * Nothing is recorded and nothing is sent from here. The observer captures the
 * checklist as it stood *before* the edit and hands that to a delayed job; the
 * unique lock on that job keeps the first dispatch of a window and drops the
 * rest, so the surviving snapshot is always the state the window started from.
 * Five minutes later the job diffs it against the live table.
 */
class FinisterreSubtaskObserver
{
    public function created(FinisterreSubtask $subtask): void
    {
        // The row is already there, so the "before" state is everything but it.
        $this->openWindow($subtask, fn(array $checklist) => array_diff_key(
            $checklist,
            [$subtask->id => null]
        ));
    }

    public function updated(FinisterreSubtask $subtask): void
    {
        // A reorder writes order_column and nothing else, and $touches bumps
        // updated_at on its own. Neither is worth an email. (The checklist's own
        // reorder() uses the query builder, so it never reaches here at all —
        // this guards host code that reorders through Eloquent.)
        if (empty(array_diff_key($subtask->getDirty(), array_flip(['order_column', 'updated_at'])))) {
            return;
        }

        if (! $subtask->wasChanged('title') && ! $subtask->wasChanged('completed')) {
            return;
        }

        // getOriginal() still holds the pre-save values here: Eloquent only
        // re-syncs them after the `updated` event has fired.
        $this->openWindow($subtask, fn(array $checklist) => array_replace($checklist, [
            $subtask->id => [
                'title'     => Typed::string($subtask->getOriginal('title')),
                'completed' => (bool)$subtask->getOriginal('completed'),
            ],
        ]));
    }

    public function deleted(FinisterreSubtask $subtask): void
    {
        // The row is gone, so put it back into the "before" state.
        $this->openWindow($subtask, fn(array $checklist) => $checklist + [
            $subtask->id => [
                'title'     => $subtask->title,
                'completed' => (bool)$subtask->completed,
            ],
        ]);
    }

    /**
     * @param  callable(array<int, array{title: string, completed: bool}>): array<int, array{title: string, completed: bool}>  $rewind
     */
    protected function openWindow(FinisterreSubtask $subtask, callable $rewind): void
    {
        // The subtasks filled in with a new task are listed in the email announcing it.
        if (PendingTaskNotifications::current()->announcesAsNew($subtask->task_id)) {
            return;
        }

        if (SubtaskNotificationsMute::isMuted($subtask->task_id) || ! self::notifiesAssigneeOf($subtask->task_id)) {
            return;
        }

        // Built on every edit, though only the one that opens the window is kept
        // — the unique lock discards the others, payload and all.
        SendSubtaskChangesNotification::dispatch(
            $subtask->task_id,
            $rewind($this->checklist($subtask->task_id))
        )
            ->delay(Typed::int(config('finisterre.subtasks.notification_delay_minutes', 30)) * 60)
            ->afterCommit();
    }

    /**
     * The task's checklist as the table currently holds it.
     *
     * @return array<int, array{title: string, completed: bool}>
     */
    protected function checklist(int $taskId): array
    {
        return DB::table(Typed::string(config('finisterre.subtasks.table_name', 'finisterre_subtasks')))
            ->where('task_id', $taskId)
            ->orderBy('order_column')
            ->orderBy('id')
            ->get(['id', 'title', 'completed'])
            ->mapWithKeys(fn(stdClass $row) => [Typed::int($row->id) => [
                'title'     => Typed::string($row->title),
                'completed' => (bool)$row->completed,
            ]])
            ->all();
    }

    /**
     * Whether an edit of the task's checklist by the signed-in user would be
     * reported: the notifications are on, and the task has an assignee who is
     * somebody else. The checklist offers its mute on the same terms.
     *
     * The assignee is read straight from the table rather than through
     * FinisterreTask: the model carries a global scope keyed off auth()->id()
     * (nobody, in a worker) and eager-loads tags, neither of which one integer
     * is worth.
     */
    public static function notifiesAssigneeOf(int $taskId): bool
    {
        if (! config('finisterre.subtasks.notify', true)) {
            return false;
        }

        // Cast both sides, so the identity check holds on drivers and user models
        // that hand integers back as strings.
        $assigneeId = Typed::nullableInt(DB::table(Typed::string(config('finisterre.table_name')))
            ->where('id', $taskId)
            ->value('assignee_id'));

        return $assigneeId !== null && $assigneeId !== Typed::nullableInt(auth()->id());
    }
}
