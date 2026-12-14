<?php

namespace Arzcode\Finisterre\Filament\Resources\FinisterreTask\Schemas;

use Arzcode\Finisterre\Contracts\FinisterreReportable;
use Arzcode\Finisterre\Enums\TaskPriorityEnum;
use Arzcode\Finisterre\Enums\TaskStatusEnum;
use Arzcode\Finisterre\Filament\Actions\QuickAssigneeAction;
use Arzcode\Finisterre\Filament\Actions\QuickFollowersAction;
use Arzcode\Finisterre\Filament\Livewire\FinisterreSubtasksComponent;
use Arzcode\Finisterre\Filament\Resources\FinisterreTask\Pages\ViewFinisterreTask;
use Arzcode\Finisterre\FinisterrePlugin;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Support\AttachmentsDisk;
use Arzcode\Finisterre\Support\TaskAccess;
use Arzcode\Finisterre\Support\TaskFollowers;
use Arzcode\Finisterre\Support\Typed;
use Arzcode\Finisterre\Support\UserModel;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\IconSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

use function Filament\Support\generate_icon_html;

/**
 * Layout of the task page: a strip of badges that double as quick actions,
 * the description and attachments, and the subtasks panel its badge brings up.
 * The comments component is appended by the page view.
 */
class Infolist
{
    public static function configure(Schema $schema): Schema
    {
        $userIsReporterOnly = FinisterrePlugin::get()->canViewOnlyTheirTasks();
        $canQuickEdit = fn(FinisterreTask $record): bool => auth()->user()?->can('update', $record) ?? false;

        return $schema
            ->columns(1)
            ->components([
                // The card image leads the page, the way it leads the board card —
                // at full resolution, since the page is several cards wide.
                ViewEntry::make('cover')
                    ->key('cover')
                    ->hiddenLabel()
                    ->view('finisterre::tasks.cover')
                    ->viewData(fn(FinisterreTask $record) => [
                        'coverUrl'      => $record->coverUrl(thumbnail: false),
                        'title'         => $record->title,
                        'position'      => $record->coverPosition(),
                        'canReposition' => $canQuickEdit($record),
                    ])
                    ->visible(fn(FinisterreTask $record) => filled($record->coverUrl())),

                // The badges on the left, when the task was created and last changed on the right.
                Flex::make([
                    Actions::make(self::quickActions($userIsReporterOnly))
                        ->key('quick_actions')
                        ->visible($canQuickEdit),

                    // Same values, no actions, for users who may only look.
                    ViewEntry::make('read_only_strip')
                        ->key('read_only_strip')
                        ->hiddenLabel()
                        ->view('finisterre::tasks.read-only-badges')
                        ->viewData(fn(FinisterreTask $record) => [
                            'showDueDate' => ! $userIsReporterOnly,
                            'followers'   => TaskFollowers::available() ? TaskFollowers::users($record) : null,
                        ])
                        ->hidden($canQuickEdit),

                    TextEntry::make('dates')
                        ->hiddenLabel()
                        ->hintIcon('heroicon-o-clock')
                        // Creation date, then how long ago it last changed; the labels live in the tooltips.
                        ->hint(fn(FinisterreTask $record) => new HtmlString(
                            '<span title="' . e(__('finisterre::finisterre.created_at')) . '">' .
                            $record->created_at->format('d/m/y H:i:s') .
                            '</span> · <span title="' . e(__('finisterre::finisterre.updated_at') . ' ' . $record->updated_at->format('d/m/y H:i:s')) . '">' .
                            e($record->updated_at->diffForHumans()) .
                            '</span>'
                        ))
                        ->alignEnd()
                        ->grow(false),
                ])
                    ->from('md')
                    ->verticallyAlignStart(),

                // A task without a description does not get an empty box for it.
                Section::make()
                    ->key('description')
                    ->compact()
                    ->visible(fn(FinisterreTask $record): bool => self::hasDescription($record))
                    ->schema([
                        TextEntry::make('description')
                            ->hiddenLabel()
                            ->html()
                            ->prose()
                            // Marks its pasted images for the card image star on the task page.
                            ->extraAttributes(['data-finisterre-editor-images' => true]),
                    ]),

                ViewEntry::make('attachments')
                    ->hiddenLabel()
                    ->view('finisterre::tasks.attachments')
                    ->viewData(fn(FinisterreTask $record) => [
                        'media'        => $record->getMedia('tasks'),
                        'coverMediaId' => $record->cover_media_id,
                        'canSetCover'  => $canQuickEdit($record),
                    ])
                    ->visible(fn(FinisterreTask $record) => $record->getMedia('tasks')->isNotEmpty()),

                // Brought up and put away by the subtasks badge of the strip, so a
                // task without subtasks does not carry an empty panel around.
                // Reporters get it on the tasks they follow or manage the checklist of.
                Section::make(__('finisterre::finisterre.subtasks.label'))
                    ->key('subtasks')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->compact()
                    ->schema([
                        Livewire::make(FinisterreSubtasksComponent::class)->key('finisterre-subtasks'),
                    ])
                    ->visible(fn(FinisterreTask $record, ViewFinisterreTask $livewire): bool => $livewire->showSubtasks
                        && (! $userIsReporterOnly
                            || TaskFollowers::follows($record, UserModel::authId())
                            || TaskAccess::canManageSubtasks(auth()->user(), $record))),

                TextEntry::make('subject')
                    ->label(__('finisterre::finisterre.related_record'))
                    ->visible(fn(FinisterreTask $record) => $record->subject instanceof FinisterreReportable)
                    ->state(fn(FinisterreTask $record): ?HtmlString => $record->subjectReportLink()),
            ]);
    }

    /**
     * One badge per value. Status, priority and assignee change with a single
     * click from a dropdown; followers, tags, due date and attachments open a
     * one-field modal, and the subtasks badge shows or hides their panel.
     * Reporters keep what the form allowed them: status, priority and tags, and
     * the subtasks when they may manage them.
     *
     * @return array<Action|ActionGroup>
     */
    protected static function quickActions(bool $userIsReporterOnly): array
    {
        // An ActionGroup does not resolve its record through the schema
        // component the way a plain Action does, so bind it explicitly or
        // the trigger's label/color closures receive null.
        $bindRecord = fn(Component $schemaComponent) => $schemaComponent->getRecord();

        $statusActions = TaskStatusEnum::filteredCases()
            ->map(fn(TaskStatusEnum $status): Action => Action::make('status_' . $status->value)
                ->label($status->getLabel())
                ->icon(fn(FinisterreTask $record) => $record->status === $status ? Heroicon::Check : null)
                ->action(fn(FinisterreTask $record, ViewFinisterreTask $livewire) => $livewire->applyQuickUpdate(
                    fn() => $record->update(['status' => $status])
                )))
            ->all();

        $priorityActions = collect(TaskPriorityEnum::cases())
            ->map(fn(TaskPriorityEnum $priority): Action => Action::make('priority_' . $priority->value)
                ->label($priority->getLabel())
                ->color($priority->getColor())
                ->icon(fn(FinisterreTask $record) => $record->priority === $priority ? Heroicon::Check : null)
                ->action(fn(FinisterreTask $record, ViewFinisterreTask $livewire) => $livewire->applyQuickUpdate(
                    fn() => $record->update(['priority' => $priority])
                )))
            ->all();

        return [
            ActionGroup::make($statusActions)
                ->record($bindRecord)
                ->badge()
                ->label(fn(FinisterreTask $record) => $record->status->getLabel())
                ->color(fn(FinisterreTask $record) => $record->status->getColor())
                ->icon(Heroicon::ChevronDown)
                ->iconPosition(IconPosition::After)
                ->tooltip(__('finisterre::finisterre.status'))
                ->dropdownPlacement('bottom-start'),

            ActionGroup::make($priorityActions)
                ->record($bindRecord)
                ->badge()
                ->label(fn(FinisterreTask $record) => $record->priority->getLabel())
                ->color(fn(FinisterreTask $record) => $record->priority->getColor())
                ->icon(Heroicon::ChevronDown)
                ->iconPosition(IconPosition::After)
                ->tooltip(__('finisterre::finisterre.priority'))
                ->dropdownPlacement('bottom-start'),

            QuickAssigneeAction::make()
                // Reporters could never reassign on the form either.
                ->hidden($userIsReporterOnly),

            // Not editable: shown here only so it reads next to the assignee.
            Action::make('creator')
                ->badge()
                ->color('gray')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->label(fn(FinisterreTask $record) => __('finisterre::finisterre.created_by') . ': ' . $record->creatorName())
                ->extraAttributes(['style' => 'pointer-events: none']),

            QuickFollowersAction::make(),

            Action::make('quick_due_at')
                ->badge()
                ->color(fn(FinisterreTask $record) => $record->due_at?->isPast() && $record->status !== TaskStatusEnum::Done ? 'danger' : 'gray')
                ->icon(Heroicon::OutlinedCalendar)
                ->label(fn(FinisterreTask $record) => $record->due_at?->format('d/m/y') ?? __('finisterre::finisterre.no_due_date'))
                ->tooltip(__('finisterre::finisterre.due_at'))
                ->modalHeading(__('finisterre::finisterre.due_at'))
                ->modalWidth(Width::Small)
                ->fillForm(fn(FinisterreTask $record) => ['due_at' => $record->due_at])
                ->schema([
                    DatePicker::make('due_at')
                        ->label(__('finisterre::finisterre.due_at')),
                ])
                ->action(fn(array $data, FinisterreTask $record, ViewFinisterreTask $livewire) => $livewire->applyQuickUpdate(
                    fn() => $record->update(['due_at' => $data['due_at'] ?? null])
                ))
                ->hidden($userIsReporterOnly),

            Action::make('quick_tags')
                ->badge()
                ->color('success')
                ->icon(Heroicon::OutlinedTag)
                ->label(fn(FinisterreTask $record) => $record->tags->isEmpty()
                    ? __('finisterre::finisterre.no_tags')
                    : $record->tags->map(fn($tag) => '#' . $tag->name)->implode(' '))
                ->tooltip(__('finisterre::finisterre.tags'))
                ->modalHeading(__('finisterre::finisterre.tags'))
                ->modalWidth(Width::Medium)
                ->fillForm(fn(FinisterreTask $record) => ['tags' => $record->tags->pluck('id')->all()])
                ->schema([
                    TagsSelect::make(),
                ])
                ->action(fn(array $data, FinisterreTask $record, ViewFinisterreTask $livewire) => $livewire->applyQuickUpdate(
                    fn() => TagsSelect::persist($record, Typed::ids($data['tags'] ?? []))
                )),

            Action::make('quick_attachments')
                ->badge()
                ->color('gray')
                ->icon(Heroicon::OutlinedPaperClip)
                ->label(fn(FinisterreTask $record): HtmlString => self::withAddIcon(e((string)$record->getMedia('tasks')->count())))
                ->tooltip(__('finisterre::finisterre.attachments'))
                ->modalHeading(__('finisterre::finisterre.attachments'))
                ->modalWidth(Width::Large)
                ->modalSubmitActionLabel(__('finisterre::finisterre.save'))
                // Filling the schema with an array — even an empty one — is what makes
                // Filament load the record's existing media into the field. Mounted
                // unfilled, the field would come up empty and its own save step would
                // then treat every attachment already on the task as removed.
                ->fillForm(fn(): array => [])
                ->schema([
                    SpatieMediaLibraryFileUpload::make('attachments')
                        ->hiddenLabel()
                        ->multiple()
                        ->disk(AttachmentsDisk::name())
                        ->collection('tasks')
                        ->openable()
                        ->downloadable(),
                ])
                // The upload field writes the media itself while the modal is
                // submitted, so there is nothing left to persist here: this only
                // reloads what the page shows.
                ->action(fn(ViewFinisterreTask $livewire) => $livewire->applyQuickUpdate()),

            // The counter follows the checklist as it changes (see the view).
            Action::make('quick_subtasks')
                ->badge()
                ->color('gray')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->label(fn(FinisterreTask $record): HtmlString => self::withAddIcon(
                    view('finisterre::subtasks.counter-badge', [
                        'done'  => $record->subtasks->where('completed', true)->count(),
                        'total' => $record->subtasks->count(),
                    ])->render()
                ))
                ->tooltip(__('finisterre::finisterre.subtasks.label'))
                ->action(fn(ViewFinisterreTask $livewire) => $livewire->toggleSubtasks())
                ->hidden(fn(FinisterreTask $record): bool => $userIsReporterOnly
                    && ! TaskAccess::canManageSubtasks(auth()->user(), $record)),
        ];
    }

    /**
     * A plus after a counter, so the badge reads as something to click and not as
     * a figure only. Spaced with an inline style, which needs no compiled class.
     */
    protected static function withAddIcon(string $html): HtmlString
    {
        return new HtmlString(
            '<span style="display: inline-flex; align-items: center; gap: 0.25rem">' . $html .
            generate_icon_html(Heroicon::Plus, size: IconSize::Small)?->toHtml() . '</span>'
        );
    }

    /**
     * The editor leaves empty paragraphs behind when its text is deleted, so the
     * markup alone says nothing: there has to be text, or an image.
     */
    protected static function hasDescription(FinisterreTask $record): bool
    {
        $description = (string)$record->description;

        return str_contains($description, '<img')
            || trim(html_entity_decode(strip_tags($description)), " \t\n\r\0\x0B\u{A0}") !== '';
    }
}
