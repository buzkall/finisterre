<?php

namespace Arzcode\Finisterre\Filament\Resources\FinisterreTask\Schemas;

use Arzcode\Finisterre\Enums\TaskPriorityEnum;
use Arzcode\Finisterre\Filament\Livewire\FinisterreSubtasksComponent;
use Arzcode\Finisterre\FinisterrePlugin;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Support\AttachmentsDisk;
use Arzcode\Finisterre\Support\EditorFiles;
use Arzcode\Finisterre\Support\TaskAccess;
use Arzcode\Finisterre\Support\TaskFollowers;
use Arzcode\Finisterre\Support\Typed;
use Arzcode\Finisterre\Support\UserModel;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;
use Illuminate\Support\Str;

/**
 * The create form is laid out like the task page it leads to: the title as
 * heading, coloured selectors for priority, assignee, tags and followers
 * where the page shows its badges, then the description and attachments.
 *
 * On edit only the long-form fields (title, description, attachments) remain:
 * the strip's values are changed from the task page, right next to the badges
 * that show them, and the due date lives there too. The subtasks close both
 * forms: written down with a new task, or the task page's live checklist on edit.
 */
class Form
{
    /**
     * Enter in a subtask adds an empty row right after it, through the repeater's own
     * add-between action, and focuses it once Livewire has rendered it. In an empty
     * row it does nothing, so holding Enter does not pile up blank rows. The rows are
     * found by an attribute of this form, not by Filament's class names. Done in the
     * browser, so it needs no view of its own; the two placeholders are filled per row.
     */
    private const string ADD_ROW_ON_ENTER = <<<'JS'
        if ($el.value.trim() === '') return;
        const rows = () => [...($el.closest('form') ?? document).querySelectorAll('[data-finisterre-subtask]')];
        const index = rows().indexOf($el);
        const count = rows().length;
        $wire.mountAction('addBetween', { afterItem: __ITEM__ }, { schemaComponent: __REPEATER__ });
        const deadline = Date.now() + 5000;
        const focusNew = () => rows().length > count
            ? rows()[index + 1]?.focus()
            : Date.now() < deadline && setTimeout(focusNew, 50);
        focusNew();
        JS;

    public static function configure(Schema $schema): Schema
    {
        $userIsReporterOnly = FinisterrePlugin::get()->canViewOnlyTheirTasks();
        $hasFollowers = TaskFollowers::available();

        // Four selectors make two rows of two: a row of four leaves the priority
        // buttons no room. Three or fewer share one row.
        $selectors = 2 + ($userIsReporterOnly ? 0 : 1) + ($hasFollowers ? 1 : 0);

        return $schema->components([
            TextInput::make('title')
                ->label(__('finisterre::finisterre.title'))
                ->required()
                ->maxLength(255)
                ->autofocus()
                ->columnSpanFull(),

            // The badge strip of the task page, as selectors: one row, one
            // column per field. Hidden whole on edit, so none of its fields
            // needs to hide itself.
            Group::make([
                ToggleButtons::make('priority')
                    ->label(__('finisterre::finisterre.priority'))
                    ->options(TaskPriorityEnum::class)
                    ->inline()
                    ->default(fn() => $userIsReporterOnly ? TaskPriorityEnum::Urgent : TaskPriorityEnum::Low)
                    ->required()
                    ->helperText(fn() => $userIsReporterOnly ? __('finisterre::finisterre.priority_help') : ''),

                UserPicker::make('assignee_id', fn() => UserModel::assignableQuery(), icon: Heroicon::OutlinedUser)
                    ->label(__('finisterre::finisterre.assignee_id'))
                    ->required()
                    ->default(config('finisterre.fallback_notifiable_id'))
                    // Reporters could never assign their own issues.
                    ->hidden($userIsReporterOnly),

                TagsSelect::make()
                    ->prefixIcon(Heroicon::OutlinedTag)
                    ->placeholder(__('finisterre::finisterre.no_tags'))
                    ->dehydrated(false)
                    ->saveRelationshipsUsing(function(FinisterreTask $record, $state): void {
                        $record->tags()->sync(Typed::array($state));
                    }),

                // The creator and the assignee follow the task anyway.
                FollowersSelect::make()
                    ->hintIcon(Heroicon::OutlinedInformationCircle, __('finisterre::finisterre.followers.help_create'))
                    ->dehydrated(false)
                    ->saveRelationshipsUsing(fn(FinisterreTask $record, $state) => FollowersSelect::persistOnCreate($record, Typed::array($state)))
                    ->visible($hasFollowers),
            ])
                ->columns($selectors === 4 ? 2 : $selectors)
                ->columnSpanFull()
                ->hiddenOn('edit'),

            // Same pairing as the task page: the description with its attachments.
            Section::make()
                ->compact()
                ->schema([
                    RichEditor::make('description')
                        ->label(__('finisterre::finisterre.description'))
                        ->fileAttachmentsDisk(AttachmentsDisk::name())
                        ->saveUploadedFileAttachmentUsing(EditorFiles::store(...))
                        // The editor ships a 3rem body, barely one line. Its content
                        // area is flex-1 inside this wrapper, so growing the wrapper
                        // is what gives the field room to write in; an inline style
                        // keeps it working in host apps that never compile our CSS.
                        ->extraInputAttributes(['style' => 'min-height: 12rem'])
                        ->columnSpanFull(),

                    SpatieMediaLibraryFileUpload::make('attachments')
                        ->label(__('finisterre::finisterre.attachments'))
                        ->multiple()
                        ->disk(AttachmentsDisk::name())
                        ->collection('tasks')
                        ->openable()
                        ->downloadable()
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),

            // The checklist the task page shows under the attachments. On create it
            // is written down with the task; on edit it is the task page's own
            // checklist, which saves every change straight away.
            Section::make(__('finisterre::finisterre.subtasks.label'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->compact()
                ->schema([
                    Repeater::make('subtasks')
                        ->hiddenLabel()
                        ->simple(
                            TextInput::make('title')
                                ->placeholder(__('finisterre::finisterre.subtasks.placeholder'))
                                ->maxLength(255)
                                // Enter adds the next row instead of submitting the form.
                                ->extraInputAttributes(fn(TextInput $component): array => self::addRowOnEnter($component))
                        )
                        // Hidden by default, and a simple repeater never draws it: made
                        // visible only so that Enter can call it.
                        ->addBetweenAction(fn(Action $action): Action => $action->visible(true))
                        ->defaultItems(0)
                        ->addActionLabel(__('finisterre::finisterre.subtasks.add'))
                        ->dehydrated(false)
                        ->saveRelationshipsUsing(fn(FinisterreTask $record, $state) => self::createSubtasks($record, Typed::array($state)))
                        ->hiddenOn('edit'),

                    Livewire::make(FinisterreSubtasksComponent::class)
                        ->key('finisterre-subtasks')
                        ->hiddenOn('create'),
                ])
                ->columnSpanFull()
                // Reporters only file tasks; the checklist is for whoever works them.
                ->visible(fn(?FinisterreTask $record): bool => ! $userIsReporterOnly
                    || ($record?->exists && TaskAccess::canManageSubtasks(auth()->user(), $record))),
        ]);
    }

    /**
     * The attributes of one subtask row's input: the marker the script finds the rows
     * by, and the script itself, aimed at this row and its repeater.
     *
     * @return array<string, string>
     */
    protected static function addRowOnEnter(TextInput $component): array
    {
        $row = $component->getContainer();

        return [
            'data-finisterre-subtask'    => '',
            'x-on:keydown.enter.prevent' => strtr(self::ADD_ROW_ON_ENTER, [
                '__ITEM__'     => Js::from(Str::afterLast(Typed::string($row->getStatePath()), '.'))->toHtml(),
                '__REPEATER__' => Js::from($row->getParentComponent()?->getKey())->toHtml(),
            ]),
        ];
    }

    /**
     * In the order the repeater holds them, skipping the rows left empty. The state
     * comes in raw (the field is not dehydrated): a row the page added is keyed by its
     * field, ['title' => …], while a row filled in from code is the title alone.
     *
     * @param  array<mixed>  $rows
     */
    protected static function createSubtasks(FinisterreTask $record, array $rows): void
    {
        $order = 0;

        foreach ($rows as $row) {
            $title = trim(Typed::string(is_array($row) ? ($row['title'] ?? null) : $row));

            if ($title === '') {
                continue;
            }

            $record->subtasks()->create([
                'title'        => $title,
                'completed'    => false,
                'order_column' => $order += 10,
            ]);
        }
    }
}
