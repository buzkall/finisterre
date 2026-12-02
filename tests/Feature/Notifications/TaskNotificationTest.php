<?php

use Arzcode\Finisterre\Enums\TaskPriorityEnum;
use Arzcode\Finisterre\Enums\TaskStatusEnum;
use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Notifications\TaskNotification;
use Arzcode\Finisterre\Notifications\TaskSmsNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Workbench\App\Models\User;

uses(RefreshDatabase::class);

beforeEach(function() {
    config([
        'finisterre.active'                     => false,
        'finisterre.table_name'                 => 'finisterre_tasks',
        'finisterre.comments.table_name'        => 'finisterre_task_comments',
        'finisterre.task_changes_table_name'    => 'finisterre_task_changes',
        'finisterre.authenticatable'            => User::class,
        'finisterre.authenticatable_table_name' => 'users',
        'finisterre.authenticatable_attribute'  => 'name',
        'finisterre.panel_slug'                 => 'admin',
        'media-library.media_model'             => Media::class,
    ]);

    if (! Schema::hasColumn('finisterre_tasks', 'subject_id')) {
        Schema::table('finisterre_tasks', function(Blueprint $table) {
            $table->nullableMorphs('subject');
        });
    }

    if (! Schema::hasTable('finisterre_subtasks')) {
        Schema::create('finisterre_subtasks', function(Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('finisterre_tasks')->cascadeOnDelete();
            $table->string('title');
            $table->boolean('completed')->default(false);
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });
    }

    if (! Schema::hasTable('finisterre_task_changes')) {
        Schema::create('finisterre_task_changes', function(Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('finisterre_tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    Route::get('/__test/tasks/{task}', fn() => 'ok')
        ->name('filament.admin.resources.finisterre-tasks.view');

    // Create comments table
    if (! Schema::hasTable('finisterre_task_comments')) {
        Schema::create('finisterre_task_comments', function(Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('finisterre_tasks')->cascadeOnDelete();
            $table->longText('comment');
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    // Create tags table
    if (! Schema::hasTable('tags')) {
        Schema::create('tags', function(Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('slug');
            $table->string('type')->nullable();
            $table->integer('order_column')->nullable();
            $table->timestamps();
        });

        Schema::create('taggables', function(Blueprint $table) {
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->morphs('taggable');
        });
    }

    // Create media table
    if (! Schema::hasTable('media')) {
        Schema::create('media', function(Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid('uuid')->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable()->index();
            $table->timestamps();
        });
    }
});

it('can create a task notification instance', function() {
    $task = FinisterreTask::factory()->create();

    $notification = new TaskNotification($task);

    expect($notification)->toBeInstanceOf(TaskNotification::class)
        ->and($notification->task)->toBeInstanceOf(FinisterreTask::class)
        ->and($notification->task->id)->toBe($task->id);
});

it('can create a task notification with changes', function() {
    $task = FinisterreTask::factory()->create();
    $changes = ['status' => 'done', 'priority' => 'high'];

    $notification = new TaskNotification($task, $changes);

    expect($notification->taskChanges)->toBe($changes);
});

it('notification uses mail channel', function() {
    $task = FinisterreTask::factory()->create();
    $notification = new TaskNotification($task);
    $user = User::factory()->create();

    $channels = $notification->via($user);

    expect($channels)->toContain('mail');
});

it('can build mail message for new task', function() {
    $creator = User::factory()->create(['name' => 'John Doe']);
    $task = FinisterreTask::factory()->create([
        'title'       => 'Test Task',
        'description' => 'Test Description',
        'creator_id'  => $creator->id,
    ]);
    $task->wasRecentlyCreated = true;

    $notification = new TaskNotification($task);
    $user = User::factory()->create();

    $mailMessage = $notification->toMail($user);

    expect($mailMessage)->toBeInstanceOf(MailMessage::class);
});

it('builds the mail message for a new task without a description', function() {
    $task = FinisterreTask::factory()->create(['description' => null]);
    $task->wasRecentlyCreated = true;

    $mailMessage = (new TaskNotification($task))->toMail(User::factory()->create());

    $body = collect($mailMessage->introLines)->map(fn($line) => (string)$line)->implode("\n");

    expect($mailMessage)->toBeInstanceOf(MailMessage::class)
        ->and($body)->toContain(__('finisterre::finisterre.created_by'));
});

it('includes the related record in the mail when the task has a reportable subject', function() {
    $subject = User::factory()->create();
    $task = FinisterreTask::factory()->create();
    $task->subject()->associate($subject)->save();

    $notification = new TaskNotification($task);
    $mailMessage = $notification->toMail(User::factory()->create());

    $body = collect($mailMessage->introLines)->map(fn($line) => (string)$line)->implode("\n");

    expect($body)->toContain($subject->getFinisterreReportLabel());
});

it('omits the related record line when the task has no subject', function() {
    $task = FinisterreTask::factory()->create();

    $notification = new TaskNotification($task);
    $mailMessage = $notification->toMail(User::factory()->create());

    $body = collect($mailMessage->introLines)->map(fn($line) => (string)$line)->implode("\n");

    expect($body)->not->toContain(' (#');
});

it('can build mail message for updated task', function() {
    $creator = User::factory()->create(['name' => 'Jane Doe']);
    $task = FinisterreTask::factory()->create([
        'title'      => 'Updated Task',
        'creator_id' => $creator->id,
    ]);
    $changes = ['status' => 'done'];

    $notification = new TaskNotification($task, $changes);
    $user = User::factory()->create();

    $mailMessage = $notification->toMail($user);

    expect($mailMessage)->toBeInstanceOf(MailMessage::class);
});

it('does not send sms notification when disabled', function() {
    Http::fake();
    config(['finisterre.sms_notification.enabled' => false]);

    $task = FinisterreTask::factory()->create(['priority' => TaskPriorityEnum::Urgent]);

    (new TaskSmsNotification($task))->toSms(User::factory()->create());

    Http::assertNothingSent();
});

it('does not send sms notification for non-urgent tasks', function() {
    config([
        'finisterre.sms_notification.enabled'           => true,
        'finisterre.sms_notification.notify_priorities' => [TaskPriorityEnum::Urgent],
    ]);

    Http::fake();

    $task = FinisterreTask::factory()->create([
        'priority' => TaskPriorityEnum::Low,
    ]);

    (new TaskSmsNotification($task))->toSms(User::factory()->create());

    Http::assertNothingSent();
});

it('includes the task creator in the sms text', function() {
    Http::fake();

    config([
        'finisterre.sms_notification.enabled'           => true,
        'finisterre.sms_notification.notify_priorities' => [TaskPriorityEnum::Urgent],
        'finisterre.sms_notification.url'               => 'https://api.smsarena.es/http/sms.php',
    ]);

    $creator = User::factory()->create(['name' => 'John Doe']);
    $task = FinisterreTask::factory()->create([
        'title'      => 'Test Task',
        'priority'   => TaskPriorityEnum::Urgent,
        'creator_id' => $creator->id,
    ]);

    (new TaskSmsNotification($task))->toSms(User::factory()->create());

    Http::assertSent(function(Request $request) use ($task) {
        return str_contains($request->url(), 'api.smsarena.es')
            && str_contains($request['text'], 'John Doe')
            && str_contains($request['text'], $task->title);
    });
});

it('sends the sms only once when the request succeeds', function() {
    Http::fake();

    config([
        'finisterre.sms_notification.enabled'           => true,
        'finisterre.sms_notification.notify_priorities' => [TaskPriorityEnum::Urgent],
        'finisterre.sms_notification.url'               => 'https://api.smsarena.es/http/sms.php',
    ]);

    $task = FinisterreTask::factory()->create(['priority' => TaskPriorityEnum::Urgent]);

    (new TaskSmsNotification($task))->toSms(User::factory()->create());

    Http::assertSentCount(1);
});

it('lists the subtasks in the email of a new task only', function() {
    $task = FinisterreTask::factory()->create();
    $task->subtasks()->create(['title' => 'Pack the books', 'completed' => false, 'order_column' => 10]);
    $user = User::factory()->create();

    $body = fn(TaskNotification $notification): string => collect($notification->toMail($user)->introLines)
        ->map(fn($line) => (string)$line)->implode("\n");

    expect($body(new TaskNotification($task)))->toContain('<li>Pack the books</li>')
        ->and($body(new TaskNotification($task, ['status' => 'doing'])))->not->toContain('Pack the books');
});

it('lists the changes with translated labels and readable values', function() {
    $assignee = User::factory()->create(['name' => 'Ana Assignee']);
    $task = FinisterreTask::factory()->create();

    $changes = [
        'status'       => 'doing',
        'priority'     => 'high',
        'assignee_id'  => $assignee->id,
        'due_at'       => '2026-10-01 09:30:00',
        'order_column' => 10,
        'updated_at'   => '2026-09-28 10:00:00',
    ];

    $body = collect((new TaskNotification($task, $changes))->toMail(User::factory()->create())->introLines)
        ->map(fn($line) => (string)$line)->implode("\n");

    expect($body)
        ->toContain('<li>' . __('finisterre::finisterre.status') . ': ' . TaskStatusEnum::Doing->getLabel() . '</li>')
        ->toContain('<li>' . __('finisterre::finisterre.priority') . ': ' . TaskPriorityEnum::High->getLabel() . '</li>')
        ->toContain('<li>' . __('finisterre::finisterre.assignee_id') . ': Ana Assignee</li>')
        ->toContain('<li>' . __('finisterre::finisterre.due_at') . ': 01-10-26 09:30</li>')
        ->not->toContain('order_column')
        ->not->toContain('updated_at');
});

it('escapes changed values and leaves out the rich text of the description', function() {
    $task = FinisterreTask::factory()->create();

    $body = collect((new TaskNotification($task, ['title' => '<b>Bold</b>', 'description' => '<p>Long text</p>']))
        ->toMail(User::factory()->create())->introLines)
        ->map(fn($line) => (string)$line)->implode("\n");

    expect($body)
        ->toContain('&lt;b&gt;Bold&lt;/b&gt;')
        ->toContain('<li>' . __('finisterre::finisterre.description') . '</li>')
        ->not->toContain('Long text');
});
