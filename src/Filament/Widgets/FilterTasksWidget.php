<?php

namespace Arzcode\Finisterre\Filament\Widgets;

use Arzcode\Finisterre\Models\FinisterreTag;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Support\Typed;
use Arzcode\Finisterre\Support\UserModel;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Livewire\Attributes\Url;

/**
 * @property-read Schema $form
 */
class FilterTasksWidget extends Widget implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    protected string $view = 'finisterre::widgets.filter-tasks-widget';
    protected int|string|array $columnSpan = 'full';

    #[Url]
    public ?string $filter_text = null;

    /** @var list<int|string> */
    #[Url]
    public array $filter_tags = [];

    #[Url]
    public ?int $filter_assignee = null;

    #[Url]
    public bool $filter_show_archived = false;

    #[Url]
    public bool $filter_with_changes = false;

    public function mount(): void
    {
        if (! $this->hasUrlFilters()) {
            $sessionFilters = Typed::array(session('finisterre.filters', []));
            $this->filter_text = Typed::nullableString($sessionFilters['filter_text'] ?? null);
            $this->filter_tags = Typed::ids($sessionFilters['filter_tags'] ?? []);
            $this->filter_assignee = Typed::nullableInt($sessionFilters['filter_assignee'] ?? null);
            $this->filter_show_archived = (bool)($sessionFilters['filter_show_archived'] ?? false);
            $this->filter_with_changes = (bool)($sessionFilters['filter_with_changes'] ?? false);
        }

        $filters = $this->getFilters();
        $this->form->fill($filters);
        $this->dispatch('filtersUpdated', $filters);
    }

    // The toggles count too: a link with only ?filter_with_changes=1 must not be
    // overwritten by whatever the session saved last.
    private function hasUrlFilters(): bool
    {
        return filled($this->filter_text)
            || $this->filter_tags !== []
            || filled($this->filter_assignee)
            || $this->filter_show_archived
            || $this->filter_with_changes;
    }

    /**
     * @return array{filter_text: ?string, filter_tags: list<int|string>, filter_assignee: ?int, filter_show_archived: bool, filter_with_changes: bool}
     */
    private function getFilters(): array
    {
        return [
            'filter_text'          => $this->filter_text,
            'filter_tags'          => $this->filter_tags,
            'filter_assignee'      => $this->filter_assignee,
            'filter_show_archived' => $this->filter_show_archived,
            'filter_with_changes'  => $this->filter_with_changes,
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->schema([
                    TextInput::make('filter_text')
                        ->label(__('finisterre::finisterre.filter.text'))
                        ->placeholder(__('finisterre::finisterre.filter.text_description'))
                        ->live(debounce: 500)
                        ->afterStateUpdated(fn() => $this->dispatchFilters())
                        ->suffixAction(
                            Action::make('clearFilterText')
                                ->label(__('finisterre::finisterre.filter.clear_text'))
                                ->icon(Heroicon::XMark)
                                ->color('gray')
                                ->visible(fn(): bool => filled($this->filter_text))
                                ->action(function(): void {
                                    $this->filter_text = null;
                                    $this->dispatchFilters();
                                })
                        )
                        ->columnSpan(1),

                    Select::make('filter_tags')
                        ->multiple()
                        ->label(__('finisterre::finisterre.tags'))
                        ->options(fn() => FinisterreTag::withType('tasks')->pluck('name', 'id'))
                        ->live()
                        ->afterStateUpdated(fn() => $this->dispatchFilters())
                        ->columnSpan(1),

                    Select::make('filter_assignee')
                        ->label(__('finisterre::finisterre.filter.assignee'))
                        ->options(fn(): array => $this->assigneeOptions())
                        ->live()
                        ->afterStateUpdated(fn() => $this->dispatchFilters())
                        ->columnSpan(1),

                    Toggle::make('filter_show_archived')
                        ->label(__('finisterre::finisterre.filter.show_archived'))
                        ->inline(false)
                        ->live()
                        ->afterStateUpdated(fn() => $this->dispatchFilters())
                        ->columnSpan(1),

                    Toggle::make('filter_with_changes')
                        ->label(__('finisterre::finisterre.filter.with_changes'))
                        ->inline(false)
                        ->live()
                        ->afterStateUpdated(fn() => $this->dispatchFilters())
                        ->columnSpan(1),
                ])
                ->columns(5)
                ->compact(),
        ]);
    }

    /**
     * The users some task is assigned to, which the user may see: the users
     * themselves are asked for, not every task to read its assignee from.
     *
     * @return array<string, string>
     */
    protected function assigneeOptions(): array
    {
        $users = UserModel::class()::query();

        return UserModel::toOptions($users
            ->whereIn(
                $users->qualifyColumn($users->getModel()->getKeyName()),
                FinisterreTask::query()->select('assignee_id')->whereNotNull('assignee_id')
            )
            ->get());
    }

    public function resetFilters(): void
    {
        $this->reset(['filter_text', 'filter_tags', 'filter_assignee', 'filter_show_archived', 'filter_with_changes']);

        $this->form->fill($this->getFilters());

        session()->forget('finisterre.filters');

        $this->dispatchFilters();
    }

    protected function dispatchFilters(): void
    {
        $filters = $this->getFilters();

        session(['finisterre.filters' => $filters]);

        $this->dispatch('filtersUpdated', $filters);
    }
}
