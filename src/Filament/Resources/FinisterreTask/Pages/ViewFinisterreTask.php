<?php

namespace Arzcode\Finisterre\Filament\Resources\FinisterreTask\Pages;

use Arzcode\Finisterre\Filament\Resources\FinisterreTask\Pages\Concerns\InteractsWithTaskPage;
use Arzcode\Finisterre\Filament\Resources\FinisterreTaskResource;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Support\AttachmentsDisk;
use Arzcode\Finisterre\Support\EditorFiles;
use Arzcode\Finisterre\Support\TaskAccess;
use Arzcode\Finisterre\Support\UserModel;
use Closure;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * The task page: what a board card opens. Shows the task compactly, lets the
 * user change status, priority, assignee, tags and due date in place, manage
 * subtasks and comment.
 *
 * @property FinisterreTask $record
 */
class ViewFinisterreTask extends ViewRecord
{
    use InteractsWithTaskPage;

    protected static string $resource = FinisterreTaskResource::class;
    protected string $view = 'finisterre::tasks.view';

    /**
     * The subtasks panel is on show when the task has subtasks, and out of the way
     * when it has none until its badge is clicked. Somebody who manages the subtasks
     * but may not edit the task has no badge to click, so for them it is always there.
     */
    public bool $showSubtasks = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $user = auth()->user();

        $this->showSubtasks = $this->record->subtasks->isNotEmpty()
            || (! ($user?->can('update', $this->record) ?? false) && TaskAccess::canManageSubtasks($user, $this->record));

        $this->clearTaskChangeIndicator();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->title;
    }

    public function getHeading(): string|Htmlable
    {
        return $this->record->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->label(__('finisterre::finisterre.edit_or_attach'))
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray'),

            $this->getCopyMarkdownAction(),

            $this->getMarkAsUnreadAction(),

            ...$this->getArchiveActions(),

            $this->getDeleteAction(),
        ];
    }

    /**
     * Promote one of the task's images to its card image, or take the card image
     * away entirely.
     *
     * Null is a first-class answer: a task is allowed to have no card image, and
     * once it has none nothing puts one back — the automatic pick only ever fires
     * on a task's very first image.
     */
    public function setCoverMedia(?int $mediaId): void
    {
        abort_unless(auth()->user()?->can('update', $this->record) ?? false, 403);

        // The id comes off the page, so it is checked against this task's own
        // attachments rather than trusted.
        if ($mediaId !== null) {
            $media = $this->record->getMedia('tasks')->firstWhere('id', $mediaId);

            abort_unless(
                $media !== null && str_starts_with((string)$media->mime_type, 'image/'),
                404
            );
        }

        $this->applyQuickUpdate(fn() => $this->record->update(['cover_media_id' => $mediaId]));
    }

    /**
     * Promote an image pasted into the description or a comment to the card image.
     *
     * The card image has to be an attachment — its thumbnail, its position and the
     * route serving it on a private disk all hang off the media row — so the image
     * is copied into the task's attachments, where it can be starred and unstarred
     * like any other. The copy remembers which file it came from, so picking the same
     * image again reuses it instead of attaching it twice.
     */
    public function setCoverFromEditorImage(string $file): void
    {
        abort_unless(auth()->user()?->can('update', $this->record) ?? false, 403);

        // The name comes off the page: it has to be a file at the disk's root that
        // this task's own description or comments load.
        abort_if($file === '' || str_contains($file, '/') || str_contains($file, '\\') || str_contains($file, '..'), 404);

        // Read fresh: a comment saved since the page loaded claims its images through
        // the query builder, which the record held here knows nothing about.
        $task = $this->record->fresh();

        abort_unless($task instanceof FinisterreTask, 404);

        $loaded = collect([$task->description])
            ->merge($task->comments()->visibleTo(UserModel::authId())->pluck('comment'))
            ->contains(fn(?string $html): bool => in_array($file, EditorFiles::imagesOnDisk($html), true));

        abort_unless($loaded, 404);

        // Loading a file from a private disk grants nothing on its own (see EditorFiles).
        abort_unless(AttachmentsDisk::isPublic() || EditorFiles::belongsTo($task, $file), 404);

        $media = $task->getMedia('tasks')
            ->first(fn(Media $media): bool => $media->getCustomProperty(FinisterreTask::COVER_SOURCE_PROPERTY) === $file)
            ?? $this->copyEditorImage($task, $file);

        $this->applyQuickUpdate(fn() => $task->update(['cover_media_id' => $media->getKey()]));
    }

    /**
     * Remember which part of the card image shows, after the user dragged the banner.
     *
     * The value is the vertical object-position percentage, stored on the cover
     * media itself. Clamped here because it comes from the browser.
     */
    public function setCoverPosition(float $position): void
    {
        abort_unless(auth()->user()?->can('update', $this->record) ?? false, 403);

        $media = $this->record->coverMedia;

        abort_unless($media instanceof Media, 404);

        $media
            ->setCustomProperty(FinisterreTask::COVER_POSITION_PROPERTY, round(max(0, min(100, $position)), 2))
            ->save();

        $this->applyQuickUpdate();
    }

    /**
     * What every change made in place ends with: the record reloaded and a saved
     * notification. Changes whose field persists on its own (the attachments upload)
     * pass nothing and only need the refresh.
     */
    public function applyQuickUpdate(?Closure $persist = null): void
    {
        if ($persist instanceof Closure) {
            $persist();
        }

        $this->refreshRecord();

        Notification::make()
            ->title(__('finisterre::finisterre.quick_update.saved'))
            ->success()
            ->send();
    }

    public function toggleSubtasks(): void
    {
        $this->showSubtasks = ! $this->showSubtasks;
    }

    /**
     * Quick actions update the record in place; reload it so the badges and
     * cached relations (tags, assignee) reflect what was just saved.
     */
    public function refreshRecord(): void
    {
        $this->record = $this->record->fresh(['tags', 'assignee', 'subtasks', 'media', 'coverMedia']) ?? abort(404);
    }

    /**
     * The pasted file stays where it is: the description or comment still loads it.
     * Only an image can be a card image, so anything else that got copied is removed
     * again rather than left behind as an attachment nobody added.
     */
    protected function copyEditorImage(FinisterreTask $task, string $file): Media
    {
        $disk = AttachmentsDisk::name();

        abort_unless(rescue(fn(): bool => Storage::disk($disk)->exists($file), false, report: false), 404);

        $media = $task->addMediaFromDisk($file, $disk)
            ->preservingOriginal()
            ->withCustomProperties([FinisterreTask::COVER_SOURCE_PROPERTY => $file])
            ->toMediaCollection('tasks', $disk);

        if (! str_starts_with((string)$media->mime_type, 'image/')) {
            $media->delete();

            abort(404);
        }

        return $media;
    }
}
