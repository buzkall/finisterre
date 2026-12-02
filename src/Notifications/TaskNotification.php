<?php

namespace Arzcode\Finisterre\Notifications;

use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Notifications\Concerns\EmbedsPrivateImages;
use Arzcode\Finisterre\Notifications\Concerns\RendersTaskHistory;
use Arzcode\Finisterre\Notifications\Concerns\UsesFinisterreMailLayout;
use Arzcode\Finisterre\Support\Typed;
use Arzcode\Finisterre\Support\UserModel;
use DateTimeInterface;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

class TaskNotification extends Notification implements ShouldQueue
{
    use EmbedsPrivateImages, Queueable, RendersTaskHistory, UsesFinisterreMailLayout;

    /**
     * @param  array<string, mixed>  $taskChanges
     */
    public function __construct(public FinisterreTask $task, public array $taskChanges = []) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The tags are read when the email is built, not carried by every task query.
        $this->task->loadMissing('tags');

        // a new task's email already shows the description above the history
        $history = $this->taskHistoryHtml($this->task, withDescription: $this->taskChanges !== []);

        $relatedRecord = $this->task->subjectReportLink();

        $mail = $this->newMailMessage($this->task)
            ->subject(__(
                'finisterre::finisterre.notification.subject',
                ['priority' => $this->task->priority->getLabel(), 'title' => $this->task->title]
            ))
            ->greeting(
                $this->taskChanges === [] ?
                    __('finisterre::finisterre.notification.greeting_new', ['title' => $this->task->title]) :
                    __('finisterre::finisterre.notification.greeting_changes', ['title' => $this->task->title])
            )
            ->line(new HtmlString('<style>img {height: auto !important}</style>'))
            ->line(__('finisterre::finisterre.created_by') . ': ' . $this->task->creatorName())
            ->when($relatedRecord, fn(MailMessage $mail) => $mail->line($relatedRecord))
            ->when(
                $this->taskChanges === [],
                function(MailMessage $mail) {
                    $attachments = $this->attachmentsLine();
                    $subtasks = $this->subtasksLine();

                    $mail
                        ->when(
                            filled($this->task->description),
                            fn(MailMessage $mail) => $mail->line(new HtmlString($this->embedImages($this->task->description)))
                        )
                        ->when($subtasks, fn(MailMessage $mail) => $mail->line($subtasks))
                        ->when($attachments, fn(MailMessage $mail) => $mail->line($attachments));
                },
                function(MailMessage $mail) {
                    $mail->line(__('finisterre::finisterre.notification.changes'));
                    $mail->line(new HtmlString('<ul>' . $this->changeLines() . '</ul>'));
                },
            )
            ->when($this->task->tags->isNotEmpty(), function(MailMessage $mail) {
                $mail->line(new HtmlString($this->task->tags->map(fn($tag) => '<span style="display:inline-block;background-color:#e5e7eb;color:#374151;padding:2px 10px;margin:2px 4px 2px 0;border-radius:9999px;font-size:13px;line-height:1.6;">#' . e($tag->name) . '</span>')->implode('')));
            })
            ->when($history, fn(MailMessage $mail) => $mail->line($history))
            ->action(
                __('finisterre::finisterre.notification.cta'),
                $this->task->viewUrl()
            )
            ->salutation(' ');

        return $this->withInlineImages($mail);
    }

    /**
     * The names of the files attached to the task, which are not sent with the email.
     * Queried rather than read from the model: the files are saved after the task, so
     * a media relation loaded while it was being created would miss them.
     */
    protected function attachmentsLine(): ?HtmlString
    {
        $names = $this->task->media()
            ->where('collection_name', 'tasks')
            ->orderBy('order_column')
            ->pluck('file_name');

        if ($names->isEmpty()) {
            return null;
        }

        return new HtmlString(
            '<strong>' . e(__('finisterre::finisterre.attachments')) . ' (' . $names->count() . '):</strong> ' .
            $names->map(fn($name) => e(Typed::string($name)))->implode(', ')
        );
    }

    /**
     * The checklist of a new task, which it may have been created with. Only an email
     * about a new task has no changes: PendingTaskNotifications sends an existing task's
     * email only for a save that changed something, and adds recipients (the followers
     * picked) only while the task is being created.
     */
    protected function subtasksLine(): ?HtmlString
    {
        $titles = $this->task->subtasks()->pluck('title');

        if ($titles->isEmpty()) {
            return null;
        }

        return new HtmlString(
            '<strong>' . e(__('finisterre::finisterre.subtasks.label')) . ':</strong><ul>' .
            $titles->map(fn($title) => '<li>' . e(Typed::string($title)) . '</li>')->implode('') .
            '</ul>'
        );
    }

    /**
     * The changed fields as list items, with translated labels and readable values.
     * Changes hold raw column values, so they are read back through a model to get
     * the enums and dates its casts produce.
     */
    protected function changeLines(): string
    {
        $changes = collect($this->taskChanges)
            ->except(['updated_at', 'order_column', 'cover_media_id', 'editor_files', 'subject_type', 'subject_id']);

        $casted = (new FinisterreTask)->setRawAttributes($changes->all());

        return $changes
            ->map(fn($value, string $key) => '<li>' . e($this->changeLabel($key)) .
                // the description is rich text: its label says enough
                ($key === 'description' ? '' : ': ' . e($this->changeValue($key, $casted))) . '</li>')
            ->implode('');
    }

    protected function changeLabel(string $key): string
    {
        return trans()->has('finisterre::finisterre.' . $key) ? __('finisterre::finisterre.' . $key) : __($key);
    }

    protected function changeValue(string $key, FinisterreTask $casted): string
    {
        $value = $casted->getAttribute($key);

        return match (true) {
            in_array($key, ['assignee_id', 'creator_id'], true) => $this->userName($value),
            $value === null                                     => '-',
            $value instanceof HasLabel                          => $this->labelText($value),
            $value instanceof DateTimeInterface                 => $value->format('d-m-y H:i'),
            is_bool($value)                                     => __('finisterre::finisterre.' . ($value ? 'yes' : 'no')),
            default                                             => Typed::string($value),
        };
    }

    protected function labelText(HasLabel $value): string
    {
        $label = $value->getLabel();

        return $label instanceof Htmlable ? $label->toHtml() : (string)$label;
    }

    protected function userName(mixed $id): string
    {
        if (blank($id)) {
            return __('finisterre::finisterre.unassigned');
        }

        $user = UserModel::class()::query()->whereKey($id)->first();

        return $user ? UserModel::displayName($user) : 'N/A';
    }
}
