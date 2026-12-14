<?php

use Arzcode\Finisterre\Enums\TaskStatusEnum;
use Arzcode\Finisterre\Filament\Pages\TasksKanbanBoard;
use Arzcode\Finisterre\Filament\Widgets\FilterTasksWidget;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Models\FinisterreTaskComment;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Workbench\App\Models\User;

beforeEach(function() {
    // Filament's Authenticate middleware 403s a user model that does not
    // implement FilamentUser unless the app runs locally.
    config()->set('app.env', 'local');

    $this->actingAs(User::factory()->create());
});

it('folds the filter panel away below the lg breakpoint', function() {
    Livewire::test(FilterTasksWidget::class)
        // Open on a desktop, folded on a phone, and reopened when a tablet is
        // turned to landscape.
        ->assertSeeHtml("open: window.matchMedia('(min-width: 1024px)').matches")
        ->assertSeeHtml('x-show="open"')
        // The button that folds it lives in the page header, not in the widget.
        ->assertSeeHtml('x-on:finisterre-toggle-filters.window="open = ! open"');
});

it('takes the empty widget row out of the page while the panel is folded', function() {
    // An empty widget still holds a row in the page content, and the gap on
    // either side of it doubles the space between the header and the board.
    Livewire::test(FilterTasksWidget::class)
        ->assertSeeHtml('x-bind:data-finisterre-filters-folded="open ? null : true"')
        ->assertSeeHtml('.fi-grid:has([data-finisterre-filters-folded])');
});

it('puts the filters button in the page header, next to the other actions', function() {
    $board = Livewire::test(TasksKanbanBoard::class);

    $button = $board->instance()->getAction('toggleFilters');

    expect($button->getLabel())->toBe(__('finisterre::finisterre.filter.label'))
        // Folding the panel is done in the browser: no round trip to the server.
        ->and($button->getAlpineClickHandler())->toBe("\$dispatch('finisterre-toggle-filters')")
        ->and($button->getLivewireClickHandler())->toBeNull()
        // And only on the screens the panel is folded on.
        ->and($button->getExtraAttributes()['class'])->toContain('lg:hidden');
});

it('counts the filters hidden behind the button', function() {
    $board = Livewire::test(TasksKanbanBoard::class);

    expect($board->instance()->activeFilterCount())->toBe(0);

    $board->call('updateFilters', [
        'filter_text'          => 'boiler',
        'filter_tags'          => [1],
        'filter_assignee'      => 1,
        'filter_show_archived' => true,
        'filter_with_changes'  => true,
    ]);

    expect($board->instance()->activeFilterCount())->toBe(5);
});

it('does not count the show archived toggle when it comes back as the string "false"', function() {
    // The same string the board query has to guard against: truthy in PHP, but
    // it means the archived tasks are hidden, which is no filter at all.
    $board = Livewire::withQueryParams([
        'taskFilters' => ['filter_show_archived' => 'false'],
    ])->test(TasksKanbanBoard::class);

    expect($board->instance()->activeFilterCount())->toBe(0);
});

it('narrows the board to the tasks with changes for the current user', function() {
    $changed = FinisterreTask::factory()->create(['title' => 'Changed for me', 'status' => TaskStatusEnum::Open, 'archived' => false]);
    $changedForOthers = FinisterreTask::factory()->create(['title' => 'Changed for somebody else', 'status' => TaskStatusEnum::Open, 'archived' => false]);
    $untouched = FinisterreTask::factory()->create(['title' => 'Nothing new', 'status' => TaskStatusEnum::Open, 'archived' => false]);

    // Creating a task already records changes for its people; start clean.
    FinisterreTask::query()->each(fn(FinisterreTask $task) => $task->taskChanges()->delete());
    $changed->taskChanges()->create(['user_id' => auth()->id()]);
    $changedForOthers->taskChanges()->create(['user_id' => User::factory()->create()->id]);

    Livewire::test(TasksKanbanBoard::class)
        ->assertSee([$changed->title, $changedForOthers->title, $untouched->title])
        ->call('updateFilters', ['filter_with_changes' => true])
        ->assertSee($changed->title)
        ->assertDontSee($changedForOthers->title)
        ->assertDontSee($untouched->title);
});

it('ignores the changes toggle when it comes back as the string "false"', function() {
    $task = FinisterreTask::factory()->create(['title' => 'Nothing new', 'status' => TaskStatusEnum::Open, 'archived' => false]);
    $task->taskChanges()->delete();

    Livewire::withQueryParams(['taskFilters' => ['filter_with_changes' => 'false']])
        ->test(TasksKanbanBoard::class)
        ->assertSee($task->title);
});

it('searches the comments too, each word in the task or in any of its comments', function() {
    $commented = FinisterreTask::factory()->create(['title' => 'Boiler check', 'description' => null, 'status' => TaskStatusEnum::Open, 'archived' => false]);
    $other = FinisterreTask::factory()->create(['title' => 'Boiler invoice', 'description' => null, 'status' => TaskStatusEnum::Open, 'archived' => false]);

    foreach (['<p>Call the <strong>plumber</strong></p>', '<p>Valve replaced</p>'] as $comment) {
        FinisterreTaskComment::factory()->create(['task_id' => $commented->id, 'comment' => $comment]);
    }

    Livewire::test(TasksKanbanBoard::class)
        ->call('updateFilters', ['filter_text' => 'boiler PLUMBER valve'])
        ->assertSee($commented->title)
        ->assertDontSee($other->title)
        ->call('updateFilters', ['filter_text' => 'invoice plumber'])
        ->assertDontSee($commented->title)
        ->assertDontSee($other->title);
});

it('finds a scheduled comment only for its author until it is sent', function() {
    $author = User::factory()->create();
    $task = FinisterreTask::factory()->create(['title' => 'Boiler check', 'description' => null, 'status' => TaskStatusEnum::Open, 'archived' => false]);
    $comment = FinisterreTaskComment::factory()->create([
        'task_id'       => $task->id,
        'comment'       => '<p>Surprise</p>',
        'creator_id'    => $author->id,
        'scheduled_for' => now()->addDay()
    ]);

    $search = fn() => Livewire::test(TasksKanbanBoard::class)->call('updateFilters', ['filter_text' => 'surprise']);

    $search()->assertDontSee($task->title);

    $reader = auth()->user();
    $this->actingAs($author);
    $search()->assertSee($task->title);

    $this->actingAs($reader);
    $comment->forceFill(['sent_at' => now()])->saveQuietly();
    $search()->assertSee($task->title);
});

it('clears the search text from the cross inside the input, shown only while there is text', function() {
    Livewire::test(FilterTasksWidget::class)
        ->assertActionHidden(TestAction::make('clearFilterText')->schemaComponent('filter_text'))
        ->set('filter_text', 'boiler')
        ->assertActionVisible(TestAction::make('clearFilterText')->schemaComponent('filter_text'))
        ->callAction(TestAction::make('clearFilterText')->schemaComponent('filter_text'))
        ->assertSet('filter_text', null)
        ->assertDispatched('filtersUpdated');

    expect(session('finisterre.filters.filter_text'))->toBeNull();
});

it('resets the changes toggle with the other filters', function() {
    Livewire::test(FilterTasksWidget::class)
        ->set('filter_with_changes', true)
        ->call('resetFilters')
        ->assertSet('filter_with_changes', false);
});

it('offers only the users some task is assigned to as assignees, without loading the tasks', function() {
    $assigned = User::factory()->create(['name' => 'Has Tasks']);
    $idle = User::factory()->create(['name' => 'No Tasks']);

    FinisterreTask::factory()->count(3)->create(['creator_id' => $assigned->id, 'assignee_id' => $assigned->id]);

    $queries = [];
    DB::listen(function($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $options = (fn() => $this->assigneeOptions())->call(new FilterTasksWidget);

    expect($options)->toBe([(string)$assigned->id => 'Has Tasks'])
        ->and($options)->not->toHaveKey((string)$idle->id)
        // One query, on the users, with the tasks as a subquery.
        ->and($queries)->toHaveCount(1)
        ->and($queries[0])->toContain('from "users"')
        ->and($queries[0])->toContain('select "assignee_id"');
});
