<?php

use Arzcode\Finisterre\Enums\TaskPriorityEnum;
use Arzcode\Finisterre\Filament\Livewire\FinisterreSubtasksComponent;
use Arzcode\Finisterre\Filament\Pages\TasksKanbanBoard;
use Arzcode\Finisterre\Filament\Resources\FinisterreTask\Pages\CreateFinisterreTask;
use Arzcode\Finisterre\Filament\Resources\FinisterreTask\Pages\EditFinisterreTask;
use Arzcode\Finisterre\FinisterrePlugin;
use Arzcode\Finisterre\Jobs\SendSubtaskChangesNotification;
use Arzcode\Finisterre\Models\FinisterreTag;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Notifications\TaskNotification;
use Arzcode\Finisterre\Notifications\TaskSmsNotification;
use Arzcode\Finisterre\Support\TaskFollowers;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Group;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Workbench\App\Models\User;

beforeEach(function() {
    Notification::fake();

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function selectorColumns(Testable $component): ?int
{
    // The selector row is the only Group in the form.
    return $component->instance()->form
        ->getComponent(fn($component): bool => $component instanceof Group, withHidden: true)
        ?->getColumns('lg');
}

it('lays the create form out like the task page', function() {
    $component = Livewire::test(CreateFinisterreTask::class)
        ->assertFormFieldVisible('title')
        ->assertFormFieldVisible('priority')
        ->assertFormFieldVisible('assignee_id')
        ->assertFormFieldVisible('tags')
        ->assertFormFieldVisible('followers')
        ->assertFormFieldVisible('description')
        ->assertFormFieldVisible('attachments')
        // The due date is set from the task page, next to the badge showing it.
        ->assertFormFieldDoesNotExist('due_at');

    // Four selectors make two rows of two.
    expect(selectorColumns($component))->toBe(2);
});

it('offers the priority as coloured buttons instead of a dropdown', function() {
    Livewire::test(CreateFinisterreTask::class)
        ->assertFormFieldExists('priority', fn(ToggleButtons $field): bool => $field->isInline()
            && $field->getColor(TaskPriorityEnum::Urgent->value) === 'danger');
});

it('creates a task from the badge selectors', function() {
    $tag = FinisterreTag::findOrCreateFromString('Boiler', 'tasks');

    Livewire::test(CreateFinisterreTask::class)
        ->fillForm([
            'title'       => 'Fix the boiler',
            'priority'    => TaskPriorityEnum::High->value,
            'assignee_id' => $this->user->getKey(),
            'tags'        => [$tag->getKey()],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $task = FinisterreTask::where('title', 'Fix the boiler')->firstOrFail();

    expect($task->priority)->toBe(TaskPriorityEnum::High)
        ->and($task->assignee_id)->toBe($this->user->getKey())
        ->and($task->tags->pluck('id')->all())->toBe([$tag->getKey()]);
});

it('hides the fields a reporter may not set', function() {
    FinisterrePlugin::get()->userCanViewOnlyTheirTasks(fn(): bool => true);

    $component = Livewire::test(CreateFinisterreTask::class)
        ->assertFormFieldVisible('priority')
        ->assertFormFieldVisible('tags')
        ->assertFormFieldHidden('assignee_id')
        ->assertFormSet(['priority' => TaskPriorityEnum::Urgent]);

    // Without the assignee, priority, tags and followers share one row.
    expect(selectorColumns($component))->toBe(3);
});

it('leaves the followers out until their table is migrated', function() {
    Schema::drop(TaskFollowers::table());
    TaskFollowers::forgetTable();

    $component = Livewire::test(CreateFinisterreTask::class)
        ->assertFormFieldHidden('followers');

    // One column per selector, so the row fills the width.
    expect(selectorColumns($component))->toBe(3);

    TaskFollowers::forgetTable();
});

it('makes the people picked followers of the new task and tells them about it', function() {
    $this->withoutDefer();
    config([
        'finisterre.sms_notification.enabled'           => true,
        'finisterre.sms_notification.notify_priorities' => [TaskPriorityEnum::Urgent]
    ]);
    $assignee = User::factory()->create();
    $follower = User::factory()->create();

    Livewire::test(CreateFinisterreTask::class)
        ->fillForm([
            'title'       => 'Paint the hall',
            'priority'    => TaskPriorityEnum::Urgent->value,
            'assignee_id' => $assignee->getKey(),
            'followers'   => [$follower->getKey(), $assignee->getKey(), $this->user->getKey()],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $task = FinisterreTask::where('title', 'Paint the hall')->firstOrFail();

    expect(TaskFollowers::ids($task))->toEqualCanonicalizing([$this->user->getKey(), $assignee->getKey(), $follower->getKey()])
        ->and($task->taskChanges()->where('user_id', $follower->getKey())->exists())->toBeTrue();

    // The text message goes to one fixed number, so it is sent once, with the assignee's notification.
    Notification::assertSentTo($follower, TaskNotification::class);
    Notification::assertNotSentTo($follower, TaskSmsNotification::class);
    Notification::assertSentToTimes($assignee, TaskNotification::class, 1);
    Notification::assertSentToTimes($assignee, TaskSmsNotification::class, 1);
    Notification::assertNotSentTo($this->user, TaskNotification::class);
});

it('does not tell the creator about the task they follow', function() {
    $this->withoutDefer();

    Livewire::test(CreateFinisterreTask::class)
        ->fillForm([
            'title'       => 'Water the plants',
            'priority'    => TaskPriorityEnum::Low->value,
            'assignee_id' => $this->user->getKey(),
            'followers'   => [$this->user->getKey()],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    Notification::assertNothingSent();
});

it('ignores a follower the host does not let be added', function() {
    $this->withoutDefer();
    $outsider = User::factory()->create();
    FinisterrePlugin::get()->modifyFollowersQueryUsing(fn($query) => $query->whereKeyNot($outsider->getKey()));

    Livewire::test(CreateFinisterreTask::class)
        ->fillForm([
            'title'       => 'Fix the gate',
            'priority'    => TaskPriorityEnum::Low->value,
            'assignee_id' => $this->user->getKey(),
            'followers'   => [$outsider->getKey()],
        ])
        ->call('create');

    $task = FinisterreTask::where('title', 'Fix the gate')->firstOrFail();

    expect($task->isFollowedBy($outsider))->toBeFalse();
    Notification::assertNotSentTo($outsider, TaskNotification::class);
});

it('creates the task with its subtasks, in order and without the empty rows', function() {
    Livewire::test(CreateFinisterreTask::class)
        ->assertFormFieldVisible('subtasks')
        ->fillForm([
            'title'       => 'Move the office',
            'priority'    => TaskPriorityEnum::Low->value,
            'assignee_id' => $this->user->getKey(),
            'subtasks'    => ['Pack the books', '  ', 'Book the van'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $task = FinisterreTask::where('title', 'Move the office')->firstOrFail();

    expect($task->subtasks->pluck('title')->all())->toBe(['Pack the books', 'Book the van'])
        ->and($task->subtasks->pluck('completed')->unique()->all())->toBe([false]);
});

it('lists the subtasks in the new task email instead of announcing them as changes', function() {
    Queue::fake();
    config(['finisterre.subtasks.notify' => true]);
    $assignee = User::factory()->create();

    Livewire::test(CreateFinisterreTask::class)
        ->fillForm([
            'title'       => 'Plan the party',
            'priority'    => TaskPriorityEnum::Low->value,
            'assignee_id' => $assignee->getKey(),
            'subtasks'    => ['Send the invitations <b>now</b>'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    // The new task email goes after the response, once the subtasks are saved.
    app(DeferredCallbackCollection::class)->invoke();

    Queue::assertNotPushed(SendSubtaskChangesNotification::class);
    Notification::assertSentTo($assignee, TaskNotification::class, function(TaskNotification $notification) use ($assignee): bool {
        $body = collect($notification->toMail($assignee)->introLines)->map(fn($line) => (string)$line)->implode("\n");

        return str_contains($body, '<li>Send the invitations &lt;b&gt;now&lt;/b&gt;</li>');
    });
});

it('leaves the subtasks off the create form of a reporter', function() {
    FinisterrePlugin::get()->userCanViewOnlyTheirTasks(fn(): bool => true);

    Livewire::test(CreateFinisterreTask::class)
        ->assertFormFieldHidden('subtasks');
});

it('adds a row right after the subtask enter is pressed in', function() {
    // Two rows, added and typed into the way the page does it.
    $component = Livewire::test(CreateFinisterreTask::class)
        ->call('mountAction', 'add', [], ['schemaComponent' => 'form.subtasks'])
        ->call('mountAction', 'add', [], ['schemaComponent' => 'form.subtasks']);

    [$packRow, $vanRow] = array_keys($component->get('data.subtasks'));

    $component
        ->set("data.subtasks.{$packRow}.title", 'Pack the books')
        ->set("data.subtasks.{$vanRow}.title", 'Book the van');

    // Enter in the first row runs the script that row carries.
    preg_match_all(
        "/mountAction\\('addBetween', \\{ afterItem: '([^']+)' \\}, \\{ schemaComponent: '([^']+)' \\}\\)/",
        html_entity_decode($component->html()),
        $calls,
        PREG_SET_ORDER
    );

    expect($calls)->toHaveCount(2)
        ->and($calls[0][1])->toBe($packRow)
        ->and($component->html())->toContain('data-finisterre-subtask');

    $component->call('mountAction', 'addBetween', ['afterItem' => $calls[0][1]], ['schemaComponent' => $calls[0][2]]);

    $rows = array_keys($component->get('data.subtasks'));

    expect($rows)->toHaveCount(3)
        ->and([$rows[0], $rows[2]])->toBe([$packRow, $vanRow]);

    $component
        ->set("data.subtasks.{$rows[1]}.title", 'Hire the movers')
        ->set('data.title', 'Move the office')
        ->set('data.priority', TaskPriorityEnum::Low->value)
        ->set('data.assignee_id', $this->user->getKey())
        ->call('create')
        ->assertHasNoFormErrors();

    expect(FinisterreTask::where('title', 'Move the office')->firstOrFail()->subtasks->pluck('title')->all())
        ->toBe(['Pack the books', 'Hire the movers', 'Book the van']);
});

it('adds no row when enter is pressed in an empty subtask', function() {
    $html = Livewire::test(CreateFinisterreTask::class)
        ->fillForm(['subtasks' => ['']])
        ->html();

    expect(html_entity_decode($html))->toContain("if (\$el.value.trim() === '') return;");
});

it('shows the live checklist on the edit form', function() {
    $task = FinisterreTask::factory()->create(['creator_id' => $this->user->getKey(), 'assignee_id' => $this->user->getKey()]);
    $task->subtasks()->create(['title' => 'Buy paint', 'completed' => false, 'order_column' => 10]);

    Livewire::test(EditFinisterreTask::class, ['record' => $task->getKey()])
        ->assertFormFieldDoesNotExist('subtasks')
        ->assertSeeLivewire(FinisterreSubtasksComponent::class);
});

it('sends the breadcrumb back to the board, not to the tasks table', function() {
    $breadcrumbs = Livewire::test(CreateFinisterreTask::class)
        ->instance()
        ->getBreadcrumbs();

    expect(array_key_first($breadcrumbs))->toBe(TasksKanbanBoard::getUrl())
        ->and($breadcrumbs)->toBe([
            TasksKanbanBoard::getUrl() => __('finisterre::finisterre.tasks'),
            ''                         => __('finisterre::finisterre.create_task'),
        ]);
});

it('sends the breadcrumb to the tasks table for a user who may not see every task', function() {
    FinisterrePlugin::get()->userCanViewAllTasks(fn(): bool => false);

    $breadcrumbs = Livewire::test(CreateFinisterreTask::class)
        ->instance()
        ->getBreadcrumbs();

    expect($breadcrumbs)->not->toHaveKey(TasksKanbanBoard::getUrl());
});
