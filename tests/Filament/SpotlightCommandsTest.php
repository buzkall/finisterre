<?php

use Arzcode\Finisterre\Filament\Pages\TasksKanbanBoard;
use Arzcode\Finisterre\Filament\Resources\FinisterreTask\Pages\CreateFinisterreTask;
use Arzcode\Finisterre\Filament\Resources\FinisterreTask\Pages\ListFinisterreTasks;
use Arzcode\Finisterre\Filament\Resources\FinisterreTaskResource;
use Arzcode\Finisterre\FinisterrePlugin;
use Filament\Facades\Filament;
use LivewireUI\Spotlight\Spotlight;
use LivewireUI\Spotlight\SpotlightCommand;
use pxlrbt\FilamentSpotlight\Commands\ResourceCommand;
use pxlrbt\FilamentSpotlight\SpotlightPlugin;
use Workbench\App\Models\User;

beforeEach(function() {
    Spotlight::$commands = [];

    $this->actingAs(User::factory()->create());
});

afterEach(function() {
    Spotlight::$commands = [];
});

/**
 * The names of the commands Spotlight registers for the current user, as the
 * plugin does inside Filament::serving().
 *
 * @return array<int, string>
 */
function spotlightCommandNames(): array
{
    Spotlight::$commands = [];

    SpotlightPlugin::registerNavigation(Filament::getPanel('admin'));

    return collect(Spotlight::$commands)
        ->map(fn(SpotlightCommand $command): string => $command->getName())
        ->values()
        ->all();
}

describe('the board command', function() {
    it('is offered to those who see all tasks', function() {
        expect(spotlightCommandNames())->toContain('Tareas');
    });

    it('is not offered to those who cannot open the board', function() {
        FinisterrePlugin::get()->userCanViewAllTasks(fn(): bool => false);

        expect(spotlightCommandNames())->not->toContain('Tareas')
            ->and(TasksKanbanBoard::shouldRegisterSpotlight())->toBeFalse();
    });

    it('is not offered while finisterre is inactive', function() {
        config()->set('finisterre.active', false);

        expect(TasksKanbanBoard::shouldRegisterSpotlight())->toBeFalse();
    });
});

describe('the list command', function() {
    it('is not offered to those who see all tasks, who have the board', function() {
        expect(spotlightCommandNames())->not->toContain('Tareas / Listado')
            ->and(ListFinisterreTasks::shouldRegisterSpotlight())->toBeFalse();
    });

    it('is offered to those who see only their tasks', function() {
        FinisterrePlugin::get()
            ->userCanViewAllTasks(fn(): bool => false)
            ->userCanViewOnlyTheirTasks(fn(): bool => true);

        $names = spotlightCommandNames();

        expect(ListFinisterreTasks::shouldRegisterSpotlight())->toBeTrue()
            ->and($names)->toContain(FinisterreTaskResource::getBreadcrumb() . ' / Listado')
            ->and($names)->not->toContain('Tareas');
    });
});

describe('the resource page labels', function() {
    it('names the list and create commands after their breadcrumbs', function(string $locale, string $list, string $create) {
        app()->setLocale($locale);

        expect(ListFinisterreTasks::getNavigationLabel())->toBe($list)
            ->and(CreateFinisterreTask::getNavigationLabel())->toBe($create);
    })->with([
        'es' => ['es', 'Listado', 'Crear'],
        'en' => ['en', 'List', 'Create']
    ]);

    it('shows the create command as "Tareas / Crear"', function() {
        $command = new ResourceCommand(FinisterreTaskResource::class, CreateFinisterreTask::class, 'create');

        expect($command->getName())->toBe('Tareas / Crear');
    });
});
