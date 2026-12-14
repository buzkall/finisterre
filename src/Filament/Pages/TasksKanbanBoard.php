<?php

namespace Arzcode\Finisterre\Filament\Pages;

use Arzcode\Finisterre\Enums\TaskStatusEnum;
use Arzcode\Finisterre\Facades\Finisterre;
use Arzcode\Finisterre\Filament\Actions\ExportTasksMarkdownAction;
use Arzcode\Finisterre\Filament\Resources\FinisterreTaskResource;
use Arzcode\Finisterre\Filament\Widgets\FilterTasksWidget;
use Arzcode\Finisterre\Models\FinisterreSubtask;
use Arzcode\Finisterre\Models\FinisterreTag;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Models\FinisterreTaskChange;
use Arzcode\Finisterre\Observers\FinisterreTaskObserver;
use Arzcode\Finisterre\Support\PanelLabel;
use Arzcode\Finisterre\Support\PendingUpgrade;
use Arzcode\Finisterre\Support\TaskFollowers;
use Arzcode\Finisterre\Support\TextSearch;
use Arzcode\Finisterre\Support\Typed;
use Arzcode\Finisterre\Support\UserAvatar;
use Arzcode\Finisterre\Support\UserModel;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Infolists\Components\ViewEntry;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use LogicException;
use Relaticle\Flowforge\Board;
use Relaticle\Flowforge\BoardPage;
use Relaticle\Flowforge\Column;
use Spatie\MediaLibrary\HasMedia;

class TasksKanbanBoard extends BoardPage
{
    /**
     * Deliberately not named `filters`: Filament's Page passes a page property
     * called `filters` to every widget as an extra `pageFilters` mount param
     * (Filament\Pages\Page::getWidgetsSchemaComponents()). FilterTasksWidget has
     * no such property, so on a fresh page load — coming back to the board with
     * the filters still in the URL — the array ended up as an HTML attribute of
     * the widget's lazy-loading placeholder and blew up with "trim(): Argument
     * #1 ($string) must be of type string, array given". The name also has to
     * stay clear of flowforge's `#[Url(as: 'filters')] $tableFilters`.
     *
     * @var array<string, mixed>|null
     */
    #[Url]
    public ?array $taskFilters = null;

    protected string $view = 'finisterre::filament.pages.tasks-kanban-board';
    protected static string|null|BackedEnum $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    /** @var array<string, string> */
    protected $listeners = [
        'commentCreated' => '$refresh',
    ];

    public static function getSlug(?Panel $panel = null): string
    {
        $slug = config('finisterre.slug');

        return is_string($slug) ? $slug : parent::getSlug();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return self::canAccess();
    }

    /**
     * The task pages (view, edit, create) belong to the task resource, which has
     * no navigation item of its own for those who see the board, so the board's
     * item stays highlighted on them.
     *
     * @return array<string>
     */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [static::getRouteName(), FinisterreTaskResource::getRouteBaseName() . '.*'];
    }

    public static function canAccess(): bool
    {
        // Route::has() guards against the board's slug colliding with an existing
        // route in the host panel: when that happens the board page route isn't
        // registered, so linking to it from the navigation would 500 the whole
        // panel. Hiding it instead degrades gracefully (re-run the installer to
        // pick a free slug).
        return config('finisterre.active', false)
            && Finisterre::get()->canViewAllTasks()
            && Route::has(static::getRouteName());
    }

    /**
     * Offered in Spotlight (pxlrbt/filament-spotlight) only to those who can open
     * the board. The plugin's PageCommand never asks a page for access, so this is
     * the only check; it runs per user, because the plugin registers its commands
     * inside Filament::serving(), once the user is authenticated.
     */
    public static function shouldRegisterSpotlight(): bool
    {
        return static::canAccess();
    }

    public function getTitle(): string|Htmlable
    {
        return PanelLabel::plural();
    }

    public static function getNavigationLabel(): string
    {
        return PanelLabel::plural();
    }

    /**
     * On a phone the header actions show only their icons (see
     * `.finisterre-icon-only-mobile` in the plugin styles), so they fit in one row.
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('finisterre::finisterre.create_task'))
                ->icon(Heroicon::Plus)
                ->url(FinisterreTaskResource::getUrl('create'))
                ->createAnother(false)
                ->keyBindings(['mod+b'])
                ->extraAttributes(['class' => 'finisterre-icon-only-mobile'], merge: true),

            ExportTasksMarkdownAction::make()
                ->extraAttributes(['class' => 'finisterre-icon-only-mobile'], merge: true),

            Action::make('finisterreSettings')
                ->label(__('finisterre::finisterre.settings.nav_label'))
                ->icon(Heroicon::Cog6Tooth)
                ->color('gray')
                ->extraAttributes(['class' => 'finisterre-icon-only-mobile'], merge: true)
                ->url(fn(): string => ManageFinisterreSettings::getUrl())
                ->visible(fn(): bool => Finisterre::get()->canConfigure()),

            // An upgrade that still has migrations to run says so here, to the people
            // who can do something about it, and leads to the page that runs them.
            Action::make('finisterreUpgrade')
                ->label(__('finisterre::finisterre.settings.upgrade_action'))
                ->icon(Heroicon::ArrowPath)
                ->color('warning')
                ->extraAttributes(['class' => 'finisterre-icon-only-mobile'], merge: true)
                ->badge(fn(): int => count(PendingUpgrade::appliable()))
                ->url(fn(): string => ManageFinisterreSettings::getUrl())
                ->visible(fn(): bool => Finisterre::get()->canConfigure() && PendingUpgrade::appliable() !== []),

            // The panel this folds and unfolds is the filter widget below, so the
            // click never leaves the browser: it dispatches the event the widget
            // listens for. From `lg` up the panel is always open and the button is
            // not rendered.
            Action::make('toggleFilters')
                ->label(__('finisterre::finisterre.filter.label'))
                ->icon(Heroicon::Funnel)
                ->color('gray')
                ->badge(fn(): ?int => $this->activeFilterCount() ?: null)
                ->alpineClickHandler("\$dispatch('finisterre-toggle-filters')")
                ->extraAttributes(['class' => 'lg:hidden finisterre-icon-only-mobile'], merge: true),
        ];
    }

    /**
     * How many filters are narrowing the board right now.
     *
     * The panel is folded away on a phone, so the button that unfolds it has to
     * say when something is hidden behind it: a filter left on is otherwise
     * invisible and the board just looks like it is missing tasks.
     */
    public function activeFilterCount(): int
    {
        return collect([
            filled($this->taskFilters['filter_text'] ?? null),
            filled($this->taskFilters['filter_tags'] ?? null),
            filled($this->taskFilters['filter_assignee'] ?? null),
            // Same string "false" the board query has to guard against.
            filter_var($this->taskFilters['filter_show_archived'] ?? false, FILTER_VALIDATE_BOOLEAN),
            filter_var($this->taskFilters['filter_with_changes'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ])->filter()->count();
    }

    /** @param  array<string, mixed>  $filters */
    #[On('filtersUpdated')]
    public function updateFilters(array $filters): void
    {
        $this->taskFilters = $filters;
    }

    public function board(Board $board): Board
    {
        return $board
            ->query(fn() => $this->getFilteredQuery())
            ->recordTitleAttribute('title')
            ->columnIdentifier('status')
            ->positionIdentifier('order_column')
            ->columns($this->getColumns())
            ->cardSchema(
                fn(Schema $schema) => $schema
                    ->components([
                        ViewEntry::make('card_info')
                            ->view('finisterre::tasks.task-card-info')
                            ->viewData(function(FinisterreTask $record): array {
                                // A task saved within a minute of its creation was never really
                                // edited, so the card keeps to the creation date alone.
                                $wasUpdated = $record->updated_at->diffInSeconds($record->created_at, true) > 60;

                                return [
                                    'assignee'         => $record->assignee_name,
                                    'assigneeInitials' => self::getInitials($record->assignee_name),
                                    'assigneeAvatar'   => UserAvatar::url($this->cardUser($record->assignee_id)),
                                    'followers'        => ($cardFollowers = $this->cardFollowers($record))['shown'],
                                    'moreFollowers'    => $cardFollowers['more'],
                                    'priority'         => $record->priority->getLabel(),
                                    'priorityColor'    => $record->priority->getColor(),
                                    'tagNames'         => $record->tags->pluck('name'),
                                    'mediaCount'       => $record->media_count ?? 0,
                                    'commentsCount'    => $record->comments_count ?? 0,
                                    'subtasksCount'    => $record->subtasks_count ?? 0,
                                    'subtasksDone'     => $record->completed_subtasks_count ?? 0,
                                    'viewUrl'          => FinisterreTaskResource::getUrl('view', ['record' => $record->id]),
                                    'createdAt'        => $record->created_at->translatedFormat($record->created_at->isCurrentYear() ? 'j M' : 'j M y'),
                                    'createdAtFull'    => $record->created_at->isoFormat('L LT'),
                                    'updatedAt'        => $wasUpdated
                                        ? $record->updated_at->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE, short: true)
                                        : null,
                                    'updatedAtFull' => $wasUpdated ? $record->updated_at->isoFormat('L LT') : null,
                                    'hasChanges'    => (bool)$record->has_changes,
                                ];
                            }),
                    ])
            );
    }

    /**
     * Override flowforge's positioning so order_column stays a clean integer.
     *
     * Flowforge (Relaticle\Flowforge\Concerns\InteractsWithBoard) calculates a card's
     * position as the decimal midpoint between its two neighbours plus random jitter
     * (see Relaticle\Flowforge\Services\DecimalPosition), which produces long, ugly
     * decimals such as 63821.3847291500. That service is final readonly and is invoked
     * through hardcoded static calls, so the only durable seam without patching vendor
     * files is to override this protected trait method here. Instead of a midpoint we
     * renumber the whole target column sequentially (10, 20, 30, …): order_column stays
     * an integer, positions never collide, and flowforge's DecimalPosition /
     * PositionRebalancer are bypassed entirely. Columns hold few cards (<= 100), so the
     * extra updates are negligible.
     */
    protected function calculateAndUpdatePosition(
        Model $card,
        string $targetColumnId,
        ?string $afterCardId,
        ?string $beforeCardId
    ): string {
        $newPosition = '';

        // The board decides where a dragged card lands, so the observer's "a task set
        // to done goes first" rule must not override the position of the drop.
        FinisterreTaskObserver::withoutRepositioning(function() use ($card, $targetColumnId, $afterCardId, $beforeCardId, &$newPosition) {
            DB::transaction(function() use ($card, $targetColumnId, $afterCardId, $beforeCardId, &$newPosition) {
                $board = $this->getBoard();
                $query = $board->getQuery();
                $positionField = $board->getPositionIdentifierAttribute();
                $columnField = $board->getColumnIdentifierAttribute();

                if (! $query instanceof Builder || $positionField === null || $columnField === null) {
                    throw new LogicException('The kanban board needs a query, a column and a position attribute.');
                }

                $keyName = $query->getModel()->getKeyName();

                // Lock every card in the target column so concurrent moves can't race.
                $columnCards = (clone $query)
                    ->where($columnField, $targetColumnId)
                    ->lockForUpdate()
                    ->orderBy($positionField)
                    ->orderBy($keyName)
                    ->get();

                // Drop the moved card from the list (on a cross-column move it lives elsewhere).
                $others = $columnCards
                    ->reject(fn(Model $item) => Typed::string($item->getKey()) === Typed::string($card->getKey()))
                    ->values();

                // Resolve where the moved card lands from its new neighbours.
                $insertIndex = match (true) {
                    $afterCardId === null  => 0,
                    $beforeCardId === null => $others->count(),
                    default                => ($afterIndex = $others->search(
                        fn(Model $item) => Typed::string($item->getKey()) === $afterCardId
                    )) === false ? $others->count() : $afterIndex + 1,
                };

                $ordered = $others->slice(0, $insertIndex)
                    ->push($card)
                    ->concat($others->slice($insertIndex))
                    ->values();

                $columnValue = $this->resolveStatusValue($card, $columnField, $targetColumnId);

                // Renumber the column 10, 20, 30, … Sibling rows are rewritten too; the
                // FinisterreTask::saved() guard ignores order_column-only changes, so the
                // renumber never triggers assignee notifications. Timestamps are disabled
                // while renumbering: a position-only write is not a change to the task, and
                // bumping updated_at would make every card in the target column look edited.
                foreach ($ordered as $index => $item) {
                    $position = ($index + 1) * 10;

                    if (Typed::string($item->getKey()) === Typed::string($card->getKey())) {
                        $card->setAttribute($columnField, $columnValue);
                        $card->setAttribute($positionField, $position);

                        // Only a real column change is worth a new updated_at; a drag inside
                        // the same column moves nothing but the position.
                        $card->timestamps = $card->isDirty($columnField);
                        $card->save();
                        $card->timestamps = true;

                        $newPosition = (string)$position;
                    } elseif (Typed::int($item->getAttribute($positionField)) !== $position) {
                        $item->timestamps = false;
                        $item->setAttribute($positionField, $position);
                        $item->save();
                        $item->timestamps = true;
                    }
                }
            });
        });

        return $newPosition;
    }

    /** @return Builder<FinisterreTask> */
    protected function getFilteredQuery(): Builder
    {
        $table = Typed::string(config('finisterre.table_name'));
        $userTable = UserModel::class()::query()->getModel()->getTable();
        $userQuery = fn(string $column) => UserModel::class()::query()
            ->select(UserModel::nameSelectExpression())
            ->whereColumn($userTable . '.id', $table . '.' . $column)
            ->limit(1);

        $onlyWithChanges = filter_var($this->taskFilters['filter_with_changes'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return FinisterreTask::query()
            // The card image and the tags are rendered on every card, so the relations come
            // along with the board query — the counts below are subqueries and load no rows.
            ->with(['coverMedia', 'tags'])
            ->withCount([
                'comments' => fn(Builder $q) => $q->where(fn(Builder $q) => $q->whereNull('scheduled_for')->orWhereNotNull('sent_at')),
                'media',
                'subtasks',
                'subtasks as completed_subtasks_count' => self::onlyCompleted(...),
            ])
            ->addSelect([
                $table . '.*',
                'assignee_name' => $userQuery('assignee_id'),
                'creator_name'  => $userQuery('creator_id'),
            ])
            // With the filter on, every task left has changes, so the one subquery
            // filtering them is enough and the dot is a constant.
            ->when(
                $onlyWithChanges,
                fn($query) => $query->whereHas('taskChanges', self::onlyMine(...))->selectRaw('1 as has_changes'),
                fn($query) => $query->withExists(['taskChanges as has_changes' => self::onlyMine(...)])
            )
            ->when(
                $this->taskFilters['filter_tags'] ?? null,
                fn($query, $tagIds) => $query->withAnyTags(FinisterreTag::findMany(Typed::array($tagIds)))
            )
            ->when(
                $this->taskFilters['filter_text'] ?? null,
                fn($query, $text) => TextSearch::apply($query, Typed::string($text), ['title', 'description'], [
                    'visibleComments' => ['comment']
                ])
            )
            ->when(
                $this->taskFilters['filter_assignee'] ?? null,
                fn($query, $assigneeId) => $query->where('assignee_id', $assigneeId)
            )
            ->when(
                // Livewire writes the toggle to the query string as the *string*
                // "false", which is truthy, so a reload would silently unhide the
                // archived tasks without the cast.
                filter_var($this->taskFilters['filter_show_archived'] ?? false, FILTER_VALIDATE_BOOLEAN),
                fn($query) => $query,
                fn($query) => $query->notArchived()
            );
    }

    /** @param  Builder<FinisterreSubtask>  $query */
    protected static function onlyCompleted(Builder $query): void
    {
        $query->where('completed', true);
    }

    /** @param  Builder<FinisterreTaskChange>  $query */
    protected static function onlyMine(Builder $query): void
    {
        $query->where('user_id', auth()->id());
    }

    /** @return array<int, Column> */
    protected function getColumns(): array
    {
        $hiddenStatuses = Typed::array(config('finisterre.hidden_statuses', []));

        return collect(TaskStatusEnum::cases())
            ->reject(fn($status) => in_array($status->value, $hiddenStatuses))
            ->map(
                fn(TaskStatusEnum $status) => Column::make($status->value)
                    ->label($status->getLabel())
                    ->color($status->getColor())
            )
            ->values()
            ->all();
    }

    /**
     * The user models the visible cards need, keyed by id and resolved once per render.
     *
     * The board query cannot carry them: flowforge re-queries the cards through
     * its own clones (and through Filament's table query once the board is
     * filterable), so an eager load on this page's query is not guaranteed to
     * survive, and reading $record->assignee per card is a plain N+1. A card
     * only needs the model for its avatar, so they are all fetched in one go
     * the first time a card asks for one.
     *
     * @var array<int, Model>|null
     */
    protected ?array $cardUsers = null;

    protected function cardUser(?int $id): ?Model
    {
        if ($id === null) {
            return null;
        }

        if ($this->cardUsers === null) {
            $this->loadCardUsers();
        }

        return $this->cardUsers[$id] ?? null;
    }

    /** How many followers a card shows behind the assignee before it counts the rest. */
    private const int CARD_FOLLOWERS = 3;

    /**
     * Who follows each visible task, keyed by task id and read once per render,
     * for the same reason as the users above.
     *
     * @var array<int, list<int>>|null
     */
    protected ?array $cardFollowerIds = null;

    /**
     * The circles tucked in behind the assignee: everybody else who follows the
     * task, in the order they started following. The assignee is left out, since
     * the leading circle already shows them. Until the followers table exists that
     * is the creator, who the card has always shown there.
     *
     * Only the first few are people with a face; the rest are a number, so a task
     * half the company follows does not load half the company.
     *
     * @return array{shown: list<array{name: string, initials: ?string, avatar: ?string, creator: bool}>, more: int}
     */
    protected function cardFollowers(FinisterreTask $record): array
    {
        $ids = self::cardFollowersOf($this->cardFollowerIds(), $record->id, $record->assignee_id, $record->creator_id);
        $shown = [];

        foreach (array_slice($ids, 0, self::CARD_FOLLOWERS) as $id) {
            $user = $this->cardUser($id);

            if ($user instanceof Model) {
                $name = UserModel::displayName($user);

                $shown[] = [
                    'name'     => $name,
                    'initials' => self::getInitials($name),
                    'avatar'   => UserAvatar::url($user),
                    'creator'  => $id === $record->creator_id,
                ];
            }
        }

        return ['shown' => $shown, 'more' => max(0, count($ids) - self::CARD_FOLLOWERS)];
    }

    /**
     * @return array<int, list<int>>
     */
    protected function cardFollowerIds(): array
    {
        if ($this->cardFollowerIds === null) {
            $this->loadCardUsers();
        }

        return $this->cardFollowerIds ?? [];
    }

    /**
     * @param  array<int, list<int>>  $followerIds
     * @return list<int>
     */
    protected static function cardFollowersOf(array $followerIds, mixed $taskId, mixed $assigneeId, mixed $creatorId): array
    {
        $ids = TaskFollowers::available()
            ? ($followerIds[Typed::int($taskId)] ?? [])
            : TaskFollowers::normalize([$creatorId]);

        return array_values(array_diff($ids, [Typed::nullableInt($assigneeId)]));
    }

    /**
     * Every person on the board in one query, avatars included.
     *
     * One lookup per distinct user was still a query per person, and on hosts
     * that keep avatars in a media library each of those users then read its
     * media relation lazily — the N+1 the debugger reports on the board. The ids
     * come from the same filtered query the columns are built from, so only the
     * people actually on screen are loaded.
     */
    protected function loadCardUsers(): void
    {
        $table = Typed::string(config('finisterre.table_name'));

        // Only these columns are selected, so the model's eager loads (tags,
        // coverMedia) would read a missing id, which strict mode rejects.
        $tasks = $this->getFilteredQuery()
            ->reorder()
            ->select(["$table.id", "$table.assignee_id", "$table.creator_id"])
            ->toBase()
            ->get();

        $this->cardFollowerIds = [];

        if (TaskFollowers::available() && $tasks->isNotEmpty()) {
            $rows = DB::table(TaskFollowers::table())
                ->whereIn('task_id', $tasks->pluck('id'))
                ->orderBy('id')
                ->get(['task_id', 'user_id']);

            foreach ($rows as $row) {
                $this->cardFollowerIds[Typed::int($row->task_id)][] = Typed::int($row->user_id);
            }
        }

        // The follower ids are plain numbers; only the ones a card draws become users.
        $followerIds = $this->cardFollowerIds;

        $ids = $tasks
            ->flatMap(fn(object $task) => [
                $task->assignee_id,
                ...array_slice(self::cardFollowersOf($followerIds, $task->id, $task->assignee_id, $task->creator_id), 0, self::CARD_FOLLOWERS),
            ])
            ->map(fn(mixed $id): ?int => Typed::nullableInt($id))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            $this->cardUsers = [];

            return;
        }

        $query = UserModel::class()::query();

        // Hosts whose user model answers getFilamentAvatarUrl() from a media
        // library would query that relation once per user unless it comes along.
        if ($query->getModel() instanceof HasMedia) {
            $query->with('media');
        }

        $this->cardUsers = $query->findMany($ids)->keyBy(fn(Model $user) => Typed::int($user->getKey()))->all();
    }

    protected static function getInitials(?string $name): ?string
    {
        if (! $name) {
            return null;
        }

        return collect(explode(' ', $name))
            ->map(fn(string $word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->take(2)
            ->implode('');
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    protected function getHeaderWidgets(): array
    {
        return [
            FilterTasksWidget::class,
        ];
    }
}
