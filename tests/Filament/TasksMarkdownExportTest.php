<?php

use Arzcode\Finisterre\Controllers\SharedFileController;
use Arzcode\Finisterre\Enums\TaskStatusEnum;
use Arzcode\Finisterre\Filament\Pages\TasksKanbanBoard;
use Arzcode\Finisterre\FinisterrePlugin;
use Arzcode\Finisterre\Models\FinisterreSubtask;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Models\FinisterreTaskComment;
use Arzcode\Finisterre\Support\TasksMarkdownExport;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Workbench\App\Models\User;

beforeEach(function() {
    Notification::fake();
    Storage::fake('public');
    File::deleteDirectory(TasksMarkdownExport::directory());

    $this->user = User::factory()->create(['name' => 'Ana']);
    $this->actingAs($this->user);
});

afterEach(function() {
    File::deleteDirectory(TasksMarkdownExport::directory());
});

function exportTask(array $attributes = []): FinisterreTask
{
    return FinisterreTask::factory()->create([
        'status'      => TaskStatusEnum::Open,
        'description' => null,
        'creator_id'  => auth()->id(),
        'assignee_id' => auth()->id(),
        ...$attributes,
    ]);
}

/**
 * The files of an export of the tasks, by their path in the ZIP.
 *
 * @return array<string, string>
 */
function exportOf(FinisterreTask ...$tasks): array
{
    return exportContents((new TasksMarkdownExport(collect($tasks)->map->fresh()))->build());
}

/**
 * The files of an export, by their path in the ZIP.
 *
 * @return array<string, string>
 */
function exportContents(string $name): array
{
    $zip = new ZipArchive;
    $zip->open(TasksMarkdownExport::directory() . '/' . $name);

    $files = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }

    $zip->close();

    return $files;
}

it('writes the tasks, their subtasks and comments into tasks.md, and their files into assets', function() {
    Storage::disk('public')->put('shot.png', 'image bytes');

    $first = exportTask([
        'title'       => 'Login fails',
        'description' => '<p><img src="https://app.test/storage/shot.png" alt="shot"></p>',
    ]);
    $first->addMediaFromString('log line')->usingFileName('error log.txt')->toMediaCollection('tasks', 'public');
    FinisterreSubtask::factory()->create(['task_id' => $first->id, 'title' => 'Reproduce', 'completed' => false]);
    FinisterreTaskComment::factory()->create(['task_id' => $first->id, 'comment' => '<p>Seen again <img src="https://app.test/storage/shot.png" alt="again"></p>', 'creator_id' => $this->user->id]);

    $second = exportTask(['title' => 'Slow board']);

    $files = exportOf($first, $second);
    $markdown = $files['tasks.md'];

    expect($markdown)
        ->toStartWith('> 2 tareas exportadas el ')
        ->toContain("# Login fails\n")
        ->toContain('- [ ] Reproduce')
        ->toContain('Seen again')
        ->toContain('- [error-log.txt](assets/' . $first->id . '/error-log.txt)')
        // One copy of the image, however many times it is linked.
        ->toContain('![shot](assets/' . $first->id . '/shot.png)')
        ->toContain('![again](assets/' . $first->id . '/shot.png)')
        ->toContain("\n\n---\n\n# Slow board\n")
        ->not->toContain(SharedFileController::PATH)
        ->and($files['assets/' . $first->id . '/error-log.txt'])->toBe('log line')
        ->and($files['assets/' . $first->id . '/shot.png'])->toBe('image bytes')
        ->and(count($files))->toBe(3);
});

it('keeps two files of the same name apart', function() {
    $task = exportTask(['title' => 'Two logs']);
    $task->addMediaFromString('one')->usingFileName('log.txt')->toMediaCollection('tasks', 'public');
    $task->addMediaFromString('two')->usingFileName('log.txt')->toMediaCollection('tasks', 'public');

    $files = exportOf($task);

    expect($files)->toHaveKeys(['assets/' . $task->id . '/log.txt', 'assets/' . $task->id . '/log-2.txt'])
        ->and($files['tasks.md'])->toContain('(assets/' . $task->id . '/log-2.txt)');
});

it('names a file it cannot read instead of linking it', function() {
    $task = exportTask(['title' => 'Lost file']);
    $media = $task->addMediaFromString('gone')->usingFileName('gone.txt')->toMediaCollection('tasks', 'public');
    Storage::disk('public')->delete($media->getPathRelativeToRoot());

    $files = exportOf($task);

    expect($files['tasks.md'])->toContain('- [gone.txt](gone.txt)')
        ->and(count($files))->toBe(1);
});

it('clears the exports nobody downloaded after a day', function() {
    $old = (new TasksMarkdownExport(collect([exportTask()])))->build();
    touch(TasksMarkdownExport::directory() . '/' . $old, now()->subHours(25)->getTimestamp());

    $new = (new TasksMarkdownExport(collect([exportTask()])))->build();

    expect(File::exists(TasksMarkdownExport::directory() . '/' . $old))->toBeFalse()
        ->and(File::exists(TasksMarkdownExport::directory() . '/' . $new))->toBeTrue();
});

it('starts on the unfinished statuses, with their tasks listed and ticked, and leaves the archived out', function() {
    $open = exportTask(['title' => 'Open one']);
    $doing = exportTask(['title' => 'Doing one', 'status' => TaskStatusEnum::Doing]);
    exportTask(['title' => 'Done one', 'status' => TaskStatusEnum::Done]);
    exportTask(['title' => 'Archived one', 'archived' => true]);

    Livewire::test(TasksKanbanBoard::class)
        ->mountAction('exportMarkdown')
        ->assertSchemaStateSet([
            'statuses' => [TaskStatusEnum::Open->value, TaskStatusEnum::Doing->value],
            'tasks'    => [$open->id, $doing->id],
        ])
        ->assertSchemaComponentExists('statuses', 'mountedActionSchema0', fn(ToggleButtons $field): bool => $field->getOptions() === [
            TaskStatusEnum::Open->value  => TaskStatusEnum::Open->getLabel() . ' (1)',
            TaskStatusEnum::Doing->value => TaskStatusEnum::Doing->getLabel() . ' (1)',
            TaskStatusEnum::Done->value  => TaskStatusEnum::Done->getLabel() . ' (1)',
        ])
        ->assertSchemaComponentExists('tasks', 'mountedActionSchema0', fn(CheckboxList $field): bool => array_keys($field->getOptions()) === [$open->id, $doing->id]);
});

it('lists and ticks the tasks of the statuses picked', function() {
    exportTask(['title' => 'Open one']);
    $done = exportTask(['title' => 'Done one', 'status' => TaskStatusEnum::Done]);

    Livewire::test(TasksKanbanBoard::class)
        ->mountAction('exportMarkdown')
        ->fillForm(['statuses' => [TaskStatusEnum::Done->value]])
        ->assertSchemaStateSet(['tasks' => [$done->id]])
        ->assertSchemaComponentExists('tasks', 'mountedActionSchema0', fn(CheckboxList $field): bool => array_keys($field->getOptions()) === [$done->id]);
});

it('downloads the picked tasks once through a signed link', function() {
    $open = exportTask(['title' => 'Open one']);
    $done = exportTask(['title' => 'Done one', 'status' => TaskStatusEnum::Done]);

    $component = Livewire::test(TasksKanbanBoard::class)
        ->callAction('exportMarkdown', [
            'statuses' => [TaskStatusEnum::Open->value, TaskStatusEnum::Done->value],
            'tasks'    => [$open->id, $done->id],
        ])
        ->assertHasNoActionErrors();

    $link = $component->effects['redirect'];
    $name = basename(parse_url($link, PHP_URL_PATH));

    expect(exportContents($name)['tasks.md'])->toContain('# Open one')->toContain('# Done one');

    app('auth')->forgetGuards();
    auth()->logout();

    $this->get(str_replace('signature=', 'signature=0', $link))->assertForbidden();

    $response = $this->get($link)->assertOk();
    expect($response->headers->get('content-disposition'))->toMatch('/filename=tasks-\d{4}-\d{2}-\d{2}-\d{6}\.zip/');
    ob_start();
    $response->sendContent();
    ob_end_clean();

    // Deleted once sent: the link downloads it only once.
    $this->get($link)->assertNotFound();
});

it('leaves out the statuses the board hides', function() {
    config()->set('finisterre.hidden_statuses', [TaskStatusEnum::Backlog->value]);
    $open = exportTask(['title' => 'Open one']);
    exportTask(['title' => 'Backlog one', 'status' => TaskStatusEnum::Backlog]);

    Livewire::test(TasksKanbanBoard::class)
        ->mountAction('exportMarkdown')
        ->assertSchemaStateSet(['statuses' => [TaskStatusEnum::Open->value], 'tasks' => [$open->id]])
        ->assertSchemaComponentExists('statuses', 'mountedActionSchema0', fn(ToggleButtons $field): bool => array_keys($field->getOptions()) === [TaskStatusEnum::Open->value]);
});

it('refuses a task that is not on the list', function() {
    $mine = exportTask(['title' => 'Mine']);

    Livewire::test(TasksKanbanBoard::class)
        ->callAction('exportMarkdown', ['tasks' => [$mine->id, 999999]])
        ->assertHasActionErrors(['tasks.1'])
        ->assertNoRedirect();
});

it('hides the export from users who cannot configure finisterre', function() {
    FinisterrePlugin::get()->userCanConfigureFinisterre(false);

    Livewire::test(TasksKanbanBoard::class)
        ->assertActionHidden('exportMarkdown');
});
