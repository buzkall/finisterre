<?php

namespace Arzcode\Finisterre\Jobs;

use Arzcode\Finisterre\Enums\SubtaskChangeActionEnum;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Notifications\SubtaskChangesNotification;
use Arzcode\Finisterre\Support\SubtaskNotificationsMute;
use Arzcode\Finisterre\Support\Typed;
use Arzcode\Finisterre\Support\UserModel;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use stdClass;

/**
 * Reports how a task's checklist changed over the notification window.
 *
 * The window is the unique lock: the first edit dispatches this job with the
 * checklist as it stood beforehand, and every dispatch made before it runs is
 * dropped — payload included — so the surviving snapshot is the one the window
 * started from. Here it is diffed against the live table.
 *
 * Nothing is accumulated in between, which is what makes the digest report net
 * effect rather than keystrokes: a subtask added and deleted inside the window,
 * or a tick that was undone, simply is not in the diff.
 *
 * ShouldBeUniqueUntilProcessing rather than plain ShouldBeUnique, so an edit
 * landing while this runs opens the next window instead of being dropped.
 */
class SendSubtaskChangesNotification implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** How many changes the panel notification lists before it only counts the rest */
    protected const int PANEL_ENTRIES = 5;

    /**
     * The task id rather than the model: the task may be deleted during the
     * window (which would fail the job on ModelNotFoundException), and the
     * assignee may change, in which case the digest belongs to the new one.
     *
     * @param  array<int, array{title: string, completed: bool}>  $before  checklist at the start of the window
     */
    public function __construct(public int $taskId, public array $before = [])
    {
        $this->openedAt = now()->getTimestampMs();
    }

    /**
     * When the window opened, in milliseconds: the job is built by the edit that
     * opens it. A plain property rather than a promoted one, so a job queued by
     * an earlier version still reads as null instead of failing on access.
     */
    public ?int $openedAt = null;

    public function uniqueId(): string
    {
        return (string)$this->taskId;
    }

    /**
     * Safety net for a worker that dies mid-job, not the window itself — it has
     * to outlast the delay, or the lock expires while the job is still queued
     * and a second one joins it.
     */
    public function uniqueFor(): int
    {
        return Typed::int(config('finisterre.subtasks.notification_delay_minutes', 30)) * 60 + 1800;
    }

    public function handle(): void
    {
        // Muted after this window opened, even if the mute has been lifted or
        // has run out since: what changed during it is not to be reported, and
        // the changes before it go with it rather than arrive as a digest that
        // only tells half of the story.
        if (SubtaskNotificationsMute::mutedSince($this->taskId, $this->openedAt ?? 0)) {
            return;
        }

        $task = FinisterreTask::withoutGlobalScopes()->find($this->taskId);
        $assignee = $task?->assignee;

        if (! $assignee) {
            return;
        }

        $entries = $this->diff($this->checklist());

        if ($entries === []) {
            return;
        }

        $this->notify($task, $assignee, $entries);
    }

    /**
     * One line per subtask that is not where the window left it.
     *
     * @param  array<int, array{title: string, completed: bool}>  $after
     * @return list<string>
     */
    protected function diff(array $after): array
    {
        $entries = [];

        // Existing subtasks first, in checklist order, then whatever is new.
        foreach ($this->before as $id => $was) {
            if (! isset($after[$id])) {
                $entries[] = SubtaskChangeActionEnum::Deleted->line(['title' => $was['title']]);

                continue;
            }

            $is = $after[$id];

            if ($was['title'] !== $is['title']) {
                $entries[] = SubtaskChangeActionEnum::Renamed->line([
                    'original_title' => $was['title'],
                    'title'          => $is['title'],
                ]);
            }

            if ($was['completed'] !== $is['completed']) {
                $entries[] = ($is['completed']
                    ? SubtaskChangeActionEnum::Completed
                    : SubtaskChangeActionEnum::Uncompleted)->line(['title' => $is['title']]);
            }
        }

        foreach (array_diff_key($after, $this->before) as $is) {
            $entries[] = SubtaskChangeActionEnum::Added->line([
                'title' => $is['completed']
                    ? __('finisterre::finisterre.subtask_changes.done', ['title' => $is['title']])
                    : $is['title'],
            ]);
        }

        return $entries;
    }

    /**
     * @return array<int, array{title: string, completed: bool}>
     */
    protected function checklist(): array
    {
        return DB::table(Typed::string(config('finisterre.subtasks.table_name', 'finisterre_subtasks')))
            ->where('task_id', $this->taskId)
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
     * @param  list<string>  $entries
     */
    protected function notify(FinisterreTask $task, Model $assignee, array $entries): void
    {
        UserModel::notify($assignee, new SubtaskChangesNotification($task, $entries));

        Notification::make()
            ->title(__('finisterre::finisterre.subtask_changes.subject', ['title' => $task->title]))
            ->body($this->panelBody($entries))
            ->actions([
                Action::make('view')
                    ->label(__('finisterre::finisterre.subtask_changes.cta'))
                    ->button()
                    ->url($task->viewUrl()),
            ])
            ->sendToDatabase($assignee);

        $task->taskChanges()->firstOrCreate(['user_id' => $assignee->getKey()]);
    }

    /**
     * The panel notification is a narrow card, so it gets a short list: the
     * first few changes cut to one line each, and a count of the rest, which
     * the email lists in full. Inline styles, because Tailwind's preflight
     * strips the list bullets and the host's build doesn't scan this file.
     *
     * @param  list<string>  $entries
     */
    protected function panelBody(array $entries): HtmlString
    {
        $shown = array_slice($entries, 0, self::PANEL_ENTRIES);
        $hidden = count($entries) - count($shown);

        $items = collect($shown)
            ->map(fn(string $entry) => '<li>' . e(Str::limit($entry, 60)) . '</li>')
            ->implode('');

        $more = $hidden > 0
            ? '<p style="margin-top:0.25rem;">' . e(trans_choice('finisterre::finisterre.subtask_changes.more', $hidden, ['count' => $hidden])) . '</p>'
            : '';

        return new HtmlString('<ul style="list-style:disc;padding-inline-start:1rem;">' . $items . '</ul>' . $more);
    }
}
