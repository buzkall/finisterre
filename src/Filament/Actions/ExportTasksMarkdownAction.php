<?php

namespace Arzcode\Finisterre\Filament\Actions;

use Arzcode\Finisterre\Controllers\ExportDownloadController;
use Arzcode\Finisterre\Enums\TaskStatusEnum;
use Arzcode\Finisterre\Facades\Finisterre;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Support\TasksMarkdownExport;
use Arzcode\Finisterre\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

/**
 * Exports the tasks picked in its modal as a ZIP of markdown and files (see
 * TasksMarkdownExport), to size up the pending work or hand it to an assistant.
 *
 * The modal lists the tasks on the board that the user can see, archived ones
 * left out, narrowed by status: the unfinished ones to begin with. Every task
 * of the chosen statuses is ticked, and the statuses all on with "select all"
 * take the whole project. Offered to whoever may configure Finisterre, like the copy of a single
 * task, since the export carries the files without a login.
 */
class ExportTasksMarkdownAction extends Action
{
    /** Statuses whose tasks are not ticked to begin with: their work is over. */
    protected const FINISHED = [TaskStatusEnum::Done, TaskStatusEnum::Rejected];

    public static function getDefaultName(): ?string
    {
        return 'exportMarkdown';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('finisterre::finisterre.export_markdown.label'))
            ->icon(Heroicon::ArrowDownTray)
            ->color('gray')
            ->visible(fn(): bool => Finisterre::get()->canConfigure())
            ->modalHeading(__('finisterre::finisterre.export_markdown.label'))
            ->modalDescription(__('finisterre::finisterre.export_markdown.help'))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel(__('finisterre::finisterre.export_markdown.submit'))
            ->fillForm(function(): array {
                $statuses = array_values(array_diff(
                    array_keys(self::statusOptions()),
                    array_map(fn(TaskStatusEnum $status): string => $status->value, self::FINISHED)
                ));

                return ['statuses' => $statuses, 'tasks' => self::taskIds($statuses)];
            })
            ->schema([
                // Narrows the list below to these statuses and ticks every task left
                // in it, so "select all" then works within the filter.
                ToggleButtons::make('statuses')
                    ->label(__('finisterre::finisterre.export_markdown.statuses'))
                    ->options(fn(): array => self::statusOptions())
                    ->colors(fn(): array => collect(TaskStatusEnum::cases())
                        ->mapWithKeys(fn(TaskStatusEnum $status): array => [$status->value => $status->getColor()])
                        ->all())
                    ->multiple()
                    ->inline()
                    ->live()
                    ->afterStateUpdated(fn(mixed $state, Set $set) => $set('tasks', self::taskIds(Typed::array($state)))),

                CheckboxList::make('tasks')
                    ->label(__('finisterre::finisterre.export_markdown.tasks'))
                    ->options(fn(Get $get): array => self::tasks(Typed::array($get('statuses')))
                        ->mapWithKeys(fn(FinisterreTask $task): array => [$task->id => $task->title . ' · ' . $task->status->getLabel()])
                        ->all())
                    ->bulkToggleable()
                    ->searchable()
                    ->required(),
            ])
            ->action(function(array $data, Component $livewire): void {
                abort_unless(Finisterre::get()->canConfigure(), 403);

                $ids = array_map(fn(mixed $id): int => Typed::int($id), Typed::array($data['tasks'] ?? []));

                // Through the model, so the global scope keeps out any id the user cannot see.
                $tasks = self::tasks()
                    ->filter(fn(FinisterreTask $task): bool => in_array($task->id, $ids, true))
                    ->load(['tags', 'subtasks', 'media', 'assignee', 'creator']);

                $livewire->redirect(ExportDownloadController::url((new TasksMarkdownExport($tasks->values()))->build()));
            });
    }

    /**
     * The statuses that have tasks to export, with how many each.
     *
     * @return array<string, string>
     */
    protected static function statusOptions(): array
    {
        $counts = self::tasks()->countBy(fn(FinisterreTask $task): string => $task->status->value);

        return collect(TaskStatusEnum::cases())
            ->filter(fn(TaskStatusEnum $status): bool => $counts->has($status->value))
            ->mapWithKeys(fn(TaskStatusEnum $status): array => [$status->value => $status->getLabel() . ' (' . $counts[$status->value] . ')'])
            ->all();
    }

    /**
     * @param  array<mixed>  $statuses
     * @return list<int>
     */
    protected static function taskIds(array $statuses): array
    {
        return array_values(self::tasks($statuses)->modelKeys());
    }

    /**
     * The tasks the user can see, archived ones left out, by status in board
     * order and then newest first. With statuses, only the tasks in them.
     *
     * @param  array<mixed>|null  $statuses
     * @return Collection<int, FinisterreTask>
     */
    protected static function tasks(?array $statuses = null): Collection
    {
        $order = array_flip(array_map(fn(TaskStatusEnum $status): string => $status->value, TaskStatusEnum::cases()));

        return FinisterreTask::query()
            ->notArchived()
            ->when($statuses !== null, fn($query) => $query->whereIn('status', $statuses))
            ->latest()
            ->get()
            ->sortBy(fn(FinisterreTask $task): int => $order[$task->status->value])
            ->values();
    }
}
