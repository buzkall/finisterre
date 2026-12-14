<?php

use Arzcode\Finisterre\Filament\Pages\TasksKanbanBoard;
use Filament\Actions\Action;
use Livewire\Livewire;
use Workbench\App\Models\User;

beforeEach(function() {
    $this->actingAs(User::factory()->create());
});

it('gives an icon to every header button that drops its label on a phone', function() {
    $actions = collect(Livewire::test(TasksKanbanBoard::class)->instance()->getCachedHeaderActions())
        ->filter(fn(Action $action) => str_contains($action->getExtraAttributes()['class'] ?? '', 'finisterre-icon-only-mobile'));

    expect($actions->map->getName())->toContain('create');

    // Without one, the button is an empty pill once its label is hidden.
    $actions->each(fn(Action $action) => expect($action->getIcon())->not->toBeNull("{$action->getName()} has no icon"));
});
