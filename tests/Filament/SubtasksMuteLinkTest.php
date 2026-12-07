<?php

use Arzcode\Finisterre\Filament\Livewire\FinisterreSubtasksComponent;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Support\SubtaskNotificationsMute;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Workbench\App\Models\User;

beforeEach(function() {
    Notification::fake();

    config([
        'cache.default'                    => 'array',
        'finisterre.subtasks.notify'       => true,
        'finisterre.subtasks.mute_minutes' => 60,
    ]);

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('offers to mute the checklist notifications of a task assigned to somebody else', function() {
    $task = FinisterreTask::factory()->create(['assignee_id' => User::factory()->create()->id]);

    Livewire::test(FinisterreSubtasksComponent::class, ['record' => $task])
        ->assertSee(__('finisterre::finisterre.subtasks.mute', ['minutes' => 60]))
        ->call('mute')
        ->assertSee(__('finisterre::finisterre.subtasks.muted_until', [
            'time' => SubtaskNotificationsMute::until($task->id)?->format('H:i'),
        ]))
        ->call('unmute')
        ->assertSee(__('finisterre::finisterre.subtasks.mute', ['minutes' => 60]));

    expect(SubtaskNotificationsMute::isMuted($task->id))->toBeFalse();
});

it('does not offer the mute on a task assigned to the user editing it', function() {
    $task = FinisterreTask::factory()->create(['assignee_id' => $this->user->id]);

    Livewire::test(FinisterreSubtasksComponent::class, ['record' => $task])
        ->assertDontSee(__('finisterre::finisterre.subtasks.mute', ['minutes' => 60]));
});
