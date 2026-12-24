<?php

namespace Arzcode\Finisterre\Support;

use Arzcode\Finisterre\Enums\TaskPriorityEnum;
use Arzcode\Finisterre\Enums\TaskStatusEnum;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Notifications\SMSChannel;
use Arzcode\Finisterre\Notifications\TaskNotification;
use Arzcode\Finisterre\Notifications\TaskSmsNotification;
use Arzcode\Finisterre\Support\Concerns\ScopedPerRequest;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;

/**
 * Who hears about each task saved during the request, and what changed, until the one
 * notification each of them gets is sent after the response. Every notification about
 * a new or changed task goes through here.
 *
 * Several saves of a task in a request (the form, then the rest of the page's work)
 * would otherwise queue one email each, every one listing the changes of the last save
 * only, since the changes are read when the deferred callback runs. Here each save adds
 * its changes, read at that moment, and the callback takes them all at once.
 *
 * Bound as scoped, so an Octane worker or queue job starts every request without the
 * previous one's leftovers.
 */
class PendingTaskNotifications
{
    use ScopedPerRequest;

    /** @var array<string, array{task: FinisterreTask, changes: array<string, mixed>, isNew: bool, assignee: bool, recipients: list<int>, priorityBefore: ?TaskPriorityEnum}> */
    protected array $entries = [];

    /**
     * Remember a save of the task, for its assignee. A task created in this request keeps
     * being a new one for the notification, however many times it was saved after.
     *
     * @param  array<string, mixed>  $changes
     */
    public function add(FinisterreTask $task, array $changes): void
    {
        $this->queue($task, $changes, assignee: true);
    }

    /**
     * Whether the task was created in this request, so the email about it, still to be
     * sent, introduces it whole: anything else added to it meanwhile (its subtasks) is
     * already part of that introduction.
     *
     * When that email goes to nobody, the subtasks are not announced either, on purpose.
     * A task created for whoever creates it, or with no assignee, would get no subtask
     * changes email anyway: that one goes to the assignee only, never to the one editing.
     * A task created as done tells nobody about itself, so it tells nobody about its
     * checklist either.
     */
    public function announcesAsNew(int|string $taskId): bool
    {
        return $this->entries[(string)$taskId]['isNew'] ?? false;
    }

    /**
     * People besides the assignee who hear about the task (the followers picked while
     * creating it).
     *
     * @param  array<mixed>  $userIds
     */
    public function addRecipients(FinisterreTask $task, array $userIds): void
    {
        $this->queue($task, recipients: $userIds);
    }

    /**
     * Runs the work, then sends the notifications it queued right away instead of after
     * the response: for work done as another user (a sync acting as them), so that user
     * is the one left out. Tasks already pending before keep waiting for the response,
     * and the deferred callbacks of the ones sent find nothing left to send.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function sendingNow(callable $work): mixed
    {
        $pending = array_keys($this->entries);

        try {
            return $work();
        } finally {
            foreach (array_diff(array_keys($this->entries), $pending) as $key) {
                $this->send((string)$key);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  array<mixed>  $recipients
     */
    protected function queue(FinisterreTask $task, array $changes = [], bool $assignee = false, array $recipients = []): void
    {
        $key = Typed::string($task->getKey());
        $previous = $this->entries[$key] ?? null;
        // Read in the saved event, before the model syncs its original attributes: the
        // priority the task had when the request first saved it.
        $original = $task->getOriginal('priority');

        $this->entries[$key] = [
            'task'           => $task,
            'changes'        => [...($previous['changes'] ?? []), ...$changes],
            'isNew'          => ($previous['isNew'] ?? false) || ($task->wasRecentlyCreated && $changes === []),
            'assignee'       => ($previous['assignee'] ?? false) || $assignee,
            'recipients'     => TaskFollowers::normalize([...($previous['recipients'] ?? []), ...$recipients]),
            'priorityBefore' => $previous === null ? ($original instanceof TaskPriorityEnum ? $original : null) : $previous['priorityBefore'],
        ];

        // Named, so one runs per task, with whatever was added by then.
        defer(fn() => $this->send($key), 'finisterre-task-notification-' . $key);
    }

    /**
     * The assignee hears about the task, and so does anybody added to it, except the
     * one who made the change and, for the people added, its creator: they know. Nobody
     * hears about a task moved to done.
     */
    protected function send(string $key): void
    {
        $entry = $this->entries[$key] ?? null;

        unset($this->entries[$key]);

        if ($entry === null || $entry['task']->status === TaskStatusEnum::Done) {
            return;
        }

        $task = $entry['task'];
        $changes = $entry['isNew'] ? [] : $entry['changes'];
        $me = UserModel::authId();
        $assignee = $task->assignee;

        if ($entry['assignee'] && $assignee instanceof Model && $assignee->getKey() !== $me) {
            $this->notify($task, $assignee, $changes);
        }

        if ($this->createdWithTextingPriority($entry) || $this->raisedToTextingPriority($entry)) {
            // It texts one fixed number, so it goes once, whoever saved the task and
            // whether it has an assignee or not.
            (new AnonymousNotifiable)
                ->route(SMSChannel::class, config('finisterre.sms_notification.notify_to'))
                ->notify(new TaskSmsNotification($task, $entry['isNew'] ? null : $entry['priorityBefore']));
        }

        $others = array_values(array_diff($entry['recipients'], [$me, $task->creator_id, $task->assignee_id]));

        foreach (TaskFollowers::usersById($others) as $user) {
            $task->taskChanges()->firstOrCreate(['user_id' => $user->getKey()]);
            $this->notify($task, $user, $changes);
        }
    }

    /**
     * Whether a new task was saved with a priority that texts. Followers added to it
     * on their own, once its notification is sent, do not text again.
     *
     * @param  array{task: FinisterreTask, isNew: bool, assignee: bool}  $entry
     */
    protected function createdWithTextingPriority(array $entry): bool
    {
        return $entry['isNew']
            && $entry['assignee']
            && TaskSmsNotification::texts($entry['task']->priority);
    }

    /**
     * Whether an existing task moved into a priority that texts from one that does not
     * (low to urgent, say). Compared with the priority it had before the request, so
     * saving it as low and back as urgent, or moving it between two priorities that
     * both text, sends nothing.
     *
     * @param  array{task: FinisterreTask, isNew: bool, priorityBefore: ?TaskPriorityEnum}  $entry
     */
    protected function raisedToTextingPriority(array $entry): bool
    {
        return ! $entry['isNew']
            && TaskSmsNotification::texts($entry['task']->priority)
            && ! TaskSmsNotification::texts($entry['priorityBefore']);
    }

    /**
     * Tell somebody about a task by email and in the panel's notifications.
     *
     * @param  array<string, mixed>  $changes
     */
    protected function notify(FinisterreTask $task, Model $user, array $changes): void
    {
        UserModel::notify($user, new TaskNotification($task, $changes));

        Notification::make()
            ->title(__(
                'finisterre::finisterre.notification.subject',
                ['priority' => $task->priority->getLabel(), 'title' => $task->title]
            ))
            ->body($changes === [] ?
                __('finisterre::finisterre.notification.greeting_new', ['title' => $task->title]) :
                __('finisterre::finisterre.notification.greeting_changes', ['title' => $task->title]))
            ->actions([
                Action::make('view')
                    ->label(__('finisterre::finisterre.comment_notification.cta'))
                    ->button()
                    ->url($task->viewUrl()),
            ])->sendToDatabase($user);
    }
}
