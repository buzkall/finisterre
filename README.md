# Finisterre

A Filament plugin that adds a full task-management system to your panel: a Kanban board, task assignments,
threaded and schedulable comments, email and SMS notifications, issue reporting from any of your own models, and an
in-app settings page. Works with Filament v4/v5 — for Filament 3, use the [v1 branch](#quick-install-recommended).

<p align="center">
  <img src="art/logo.png" alt="Finisterre" width="300">
</p>

## Installation

### Quick install (recommended)

```bash
composer require arzcode/finisterre
php artisan finisterre:install
```

The installation command does everything wiring-related in one shot: publishes the config and migrations — including
the `tags` and `media` migrations of the spatie packages tasks lean on, when your application doesn't have those tables
yet — asks to run them, enables Finisterre (active in every environment by default — manage it from the settings page),
runs `php artisan filament:assets`, injects `FinisterrePlugin::make()` into every
`app/Providers/Filament/*PanelProvider.php`, adds `use FinisterreUserTrait;` to `app/Models/User.php`, offers to create
a Filament theme (`php artisan make:filament-theme`) for every panel that has none, appends the Tailwind `@source` lines
to every theme file, and finishes with `npm run build`.

For each step the command falls back to a printed instruction if your project doesn't match the expected shape
(different panel directory, custom User location, etc.). A panel left without a theme is called out again at the end:
without one the task board renders unstyled, however many times `npm run build` runs.

For Filament 3, use the v1 branch:

```bash
composer require arzcode/finisterre:^1.0
```

### Manual installation

If you'd rather wire things by hand, the package ships the usual "publishables". Start with:

```bash
composer require arzcode/finisterre
php artisan vendor:publish --tag="finisterre-config"
```

Publishing Filament assets is required for the kanban board's JavaScript:

```bash
php artisan filament:assets
```

Without this step, the kanban board will load but drag-and-drop will not work due to missing JavaScript assets.

By default, the package is active in every environment. To restrict it to specific environments, set a comma-separated
list in your `.env` file (or edit it later from the settings page):

```bash
FINISTERRE_ENVIRONMENTS=local,production
```

**Important:** If your Filament panel uses a different ID than `admin`, add this to your `.env`:

```bash
FINISTERRE_PANEL_SLUG=your-panel-id
```

To find your panel ID, check your `PanelProvider.php` for `->id('...')`. For example, if your panel uses
`->id('filament')`, set `FINISTERRE_PANEL_SLUG=filament`.

You can change the name of the table in the config file
You need to publish and run the migrations with:

```bash
php artisan vendor:publish --tag="finisterre-migrations"
php artisan migrate
```

If you don't already have the spatie tags package, publish the migrations

```bash
php artisan vendor:publish --provider="Spatie\Tags\TagsServiceProvider" --tag="tags-migrations"
php artisan migrate
```

Same for spatie media package

```bash
php artisan vendor:publish --provider="Spatie\MediaLibrary\MediaLibraryServiceProvider" --tag="medialibrary-migrations"
php artisan migrate
```

The tasks are linked to users, but the project can have a different model for users.
You can change the model in the config file and the name attribute column
Also, there is a trait to be included in the user's model

```
use Arzcode\Finisterre\Traits\FinisterreUserTrait;
```

Optionally, you can publish the views using

```bash
php artisan vendor:publish --tag="finisterre-views"
```

### Upgrading

After `composer update arzcode/finisterre`, run your migrations, as a deploy already does:

```bash
php artisan migrate
```

That is all a new version needs to keep working. Its schema changes are migrations the package loads itself, so there
is nothing to publish first, and the settings it adds are stored with their defaults the first time the application
boots. Until the migrations have run the panel keeps working without the feature they belong to, and users allowed to
configure Finisterre see an **Update pending** button on the board: it leads to the settings page, which lists what is
pending and applies it with one click (only Finisterre's own migrations and settings, nothing else of your application).

The migrations of versions up to 4.11 are published into `database/migrations`, and a few things are outside what
`migrate` does: the Filament assets, the theme's `@source` lines, the private attachments disk. For those there is:

```bash
php artisan finisterre:update
```

It lists every migration the package ships — and the `tags` and `media` migrations of the spatie packages it builds on —
next to the file you published for it and whether that migration has run, so you can see at a glance what a new version
added. Then it offers, one confirmation at a time, to publish the missing migrations (the spatie ones included, when
their tables are missing and nothing is published to create them), run them, seed the settings this version added,
re-publish the Filament assets and run `npm run build`. It also reports config keys that were added or dropped (your
published `config/finisterre.php` is deep-merged over the package defaults, so copying new keys over is optional), warns
when a theme file lost its `@source` lines, and when a panel has no theme at all — both count as outstanding under
`--check`, and `php artisan finisterre:install` fixes both.

Nothing is written without your confirmation, and publishing is idempotent — an already-published migration keeps the
file name it got the first time instead of being copied again under a new timestamp.

It also understands squashed migrations. If your application ran `php artisan schema:dump --prune`, the Finisterre
migrations it swallowed have no file left in `database/migrations`, only a row in the migrations table and the `INSERT`
that recreates it inside `database/schema`. Those are reported as squashed instead of missing, so the command never
publishes a fresh copy for `migrate` to run a second time against tables that already exist — and if such a copy is
already sitting in `database/migrations`, it offers to delete it.

To only report what is outstanding — useful in CI, where it exits with a non-zero status when anything is pending:

```bash
php artisan finisterre:update --check
```

### Uninstalling

```bash
php artisan finisterre:uninstall
```

It reverses the install: removes `FinisterrePlugin::make()` from your panel providers, `use FinisterreUserTrait;` from
`app/Models/User.php`, the `@source` lines from your theme files, the Finisterre entries from `.env` and the settings
rows, and then asks separately before dropping the database tables, deleting the published migrations and deleting
`config/finisterre.php`. It finishes by running `composer remove arzcode/finisterre` and `npm run build`.

## Filament Theme CSS

> **Required.** Following Filament v5 guidance, this package ships **raw CSS only** — it no longer compiles a Tailwind
> stylesheet of its own. The utility classes used in its Blade views are compiled by **your** application's Filament
> theme. Without the `@source` lines below the kanban board and task views will render unstyled.

You need a [custom Filament theme](https://filamentphp.com/docs/4.x/styling/overview) (
`php artisan make:filament-theme`). Add the following lines to your theme's CSS file (e.g.
`resources/css/filament/admin/theme.css`) so Tailwind scans the package views for classes, then rebuild your theme (
`npm run build`):

```css
@source '../../../../vendor/arzcode/finisterre/resources/views';
@source '../../../../vendor/relaticle/flowforge/resources/views';
```

The installer adds these lines automatically to each detected theme file.

The package comes with a default policy for the tasks that can be overridden in the config file and set your own policy

```php
'model_policy' => Arzcode\Finisterre\Policies\FinisterreTaskPolicy::class,
``` 

## Usage

Add the plugin to your panel provider. By default every authenticated user can view all tasks — no closure needed:

```php
use Arzcode\Finisterre\FinisterrePlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        ->plugins([
            FinisterrePlugin::make(),
        ]);
}
```

To restrict access by role, pass closures to the corresponding `user…` setters:

```php
FinisterrePlugin::make()
    ->userCanViewAllTasks(fn() => auth()->user()?->hasRole(RoleEnum::Admin))
    ->userCanViewOnlyTheirTasks(fn() => auth()->user()?->hasAnyRole([RoleEnum::Editor, RoleEnum::Manager]))
    ->userCanScheduleComments(fn() => auth()->user()?->hasRole(RoleEnum::Admin))
    ->userCanConfigureFinisterre(fn() => auth()->user()?->hasRole(RoleEnum::Admin)),
```

## Followers

Every task has followers: the people notified of its new comments. Its creator and its assignee follow it from the
start, a new assignee joins them when the task is handed over, and anybody else is added or removed by clicking the stack
of follower avatars in the badge strip of the task page, next to the assignee.

Under the comment box the followers show up as avatars (never the person writing): remove one to leave them out of that
comment only, or add somebody with the plus button after them, who then also follows the task from there on. On the
board, the followers of a task are tucked in behind the assignee's avatar on its card.

Following is also how a task is shown to somebody who cannot see all tasks. A follower outside
`userCanViewAllTasks()` finds the task in the task list and can open it, read it and comment, but not edit it: no quick
actions, no edit page, no archiving, and the subtasks are read-only. Users limited by `userCanViewOnlyTheirTasks()` keep
full access to the tasks they created, except for the subtasks, which they only read, and get this read-and-comment
access to the ones they follow. Whoever a task is assigned to keeps editing it, subtasks included, whatever they can see
otherwise. Adding followers is for whoever may edit the task. A reply by email is held to the same
rules: somebody who cannot see all tasks only comments by email on a task they follow.

To let followers work on the checklist as well (tick, add, rename, reorder and delete subtasks), turn it on. It takes a
closure too, to open it to some of them only:

```php
FinisterrePlugin::make()
    ->followersCanManageSubtasks(),
```

Any active user can be made a follower. If your users table also holds people who should never be offered (customers,
students), narrow it:

```php
FinisterrePlugin::make()
    ->modifyFollowersQueryUsing(fn(Builder $query) => $query->whereIn('role', ['admin', 'editor', 'seller'])),
```

If you replaced `finisterre.model_policy` with a policy of your own, give its `view` and `update` the same rules (see
`Arzcode\Finisterre\Support\TaskAccess`), or followers who cannot see all tasks will be able to edit the ones they follow.

Task changes (status, priority, a new assignee) are still emailed to the assignee only.

## Renaming tasks in the panel

Tasks are called *Tasks* in the navigation and on the board (and *Issues* for users restricted to
their own tasks). To call them something else — tickets, incidents, jobs — set the two labels in the config file:

```php
// config/finisterre.php
'label'        => 'Ticket',
'plural_label' => 'Tickets',
```

Both default to `null`, which keeps the translated wording. A value is passed through the translator, so a translation
key of your own (`'labels.ticket'`) works as well as a literal string.

## The task page

Clicking a card on the board (or a row in the task list) opens the task page rather than a form. It shows the title as heading, a strip of badges for status, priority, assignee, due date, followers, tags, attachment count and subtasks, the description with its attachments, and the comments below. The subtasks panel is open when the task has subtasks; on a task without any it stays away until its badge is clicked.

Every badge is a quick action for users allowed to update the task: status, priority and assignee change with one click from a dropdown; followers, tags, due date and attachments open a small modal (new tags can be created on the spot, and the attachments modal uploads new files and removes existing ones). The page updates in place after each change. Image attachments open in a lightbox; other files open in a new tab or download. The **Edit** button leads to the form, which only keeps the long-form fields: title, description and attachments.

## Card images

A task can carry a **card image**: one of its attachments, shown full-bleed across the top of its kanban card, at the top of the task page, and in the first column of the tasks list.

The first image attached to a task becomes its card image automatically. To change it, hover (or tab to) any image in the attachments list on the task page and click the star; the current card image keeps its star on show. Clicking the filled star removes the card image, and it stays removed — a task is allowed to have none, and the automatic pick only fires on a task's very first image, so attaching more files never puts one back. Deleting the attachment behind a card image clears it too.

Images pasted into the description or a comment can be used too: hover (or tap) one on the task page and click its star. The image is copied into the task's attachments — the card image is always an attachment — and that copy becomes the card image; picking the same image again reuses it. The copy records where it came from in `custom_properties.finisterre_editor_file`.

To choose which part of a tall picture shows, hover the banner at the top of the task page, click **Reposition**, drag the image up or down and click **Save position**. The position is stored on the attachment (`custom_properties.finisterre_cover_position`, 0 = top, 100 = bottom) and the board card crops at the same spot.

On the board and in the table the image is served from a `finisterre-card` conversion (600px wide, not cropped) generated after the response, so no queue worker is needed; the task page shows the original. Attachments uploaded before this feature existed have no thumbnail and are served at full size until you run:

```bash
php artisan media-library:regenerate
```

The board card itself comes from the package's own copy of flowforge's card view, which is registered in front of flowforge's on the `flowforge::` view namespace. If your application has published its own `resources/views/vendor/flowforge/livewire/card.blade.php`, yours wins and no card image is rendered — copy the cover block out of `vendor/arzcode/finisterre/resources/views/vendor/flowforge/livewire/card.blade.php` into it.

## Private attachments

Attachments go to Laravel's `public` disk unless you choose otherwise, and there anybody who has a file's URL can open it without logging in. To keep every file private (attachments, card images and their thumbnails, and the images pasted into descriptions and comments), store them on a disk outside `public/`.

`php artisan finisterre:install` asks whether to, and `php artisan finisterre:update` offers the switch to any application still on the public disk. Either one adds the disk to `config/filesystems.php`, sets `attachments_disk` in `config/finisterre.php` (publishing that file if needed) and moves the files already uploaded. `finisterre:update --check` counts a public disk, and files left behind on it, as outstanding. If your configuration is cached, run `php artisan config:cache` again afterwards.

To do it by hand:

1. Add the disk to `config/filesystems.php`. The `url` has to be `/storage/finisterre-files`, the path the package serves it from:

    ```php
    'finisterre' => [
        'driver'     => 'local',
        'root'       => storage_path('app/finisterre-files'),
        'url'        => env('APP_URL') . '/storage/finisterre-files',
        'visibility' => 'public', // file permissions only: the root is outside public/
        'throw'      => false,
    ],
    ```

2. Point Finisterre at it in `config/finisterre.php`:

    ```php
    'attachments_disk' => 'finisterre',
    ```

With any disk other than `public`, the package registers `/storage/finisterre-files/{id}/{file}` (attachments and their conversions) and `/storage/finisterre-files/{file}` (rich editor images). A file is only served to a user logged in on `finisterre.guard` who can see the task it belongs to: the task policy's `viewAny` and `view`, and for users who cannot see all tasks, only the tasks they follow (and, when limited by `userCanViewOnlyTheirTasks()`, the ones they created). Guests are refused. A rich editor image belongs to the task it was first saved in from the session that uploaded it (listed in the task's `editor_files` column), and is served only while a description or comment of that task loads it: writing its URL into another task unlocks nothing, and until it is saved only its uploader is shown it. Notification emails embed the images instead of linking to them.

Earlier versions asked you to call `(new FilamentRouteController)()` from `bootstrap/app.php`. That is no longer needed, and leaving it in does not register the routes twice.

### Moving images off the public disk

Switching the disk only changes where new files go. Images pasted into descriptions and comments before that still load from `/storage/…` on the public disk. Move them, and rewrite the HTML that loads them, with:

```bash
php artisan finisterre:privatize-attachments          # dry run: reports what it would do
php artisan finisterre:privatize-attachments --force  # moves the files and rewrites the HTML
```

Run the migrations first: the command records each moved image as belonging to the tasks that load it, and refuses to run until the `editor_files` column exists. A file missing from both disks is left as it was and listed. An attachment with a file that cannot be copied is left on the public disk, and whatever of it had been copied already is removed from the private one. `--keep-originals` copies instead of moving, and `--from=` names a source disk other than `public`. The command does not move media library attachments: those stay on the disk they were uploaded to.

## Settings page

Most configuration can be managed at runtime from an in-app **settings page** instead of editing the config file. It is
opened from a header action (⚙️) on the Kanban board — it is intentionally hidden from the navigation menu — and is
gated by `userCanConfigureFinisterre()`. Nobody can open it until you allow someone: the default is **closed** (before
4.14.0 it was open to every user of the panel). The settings include the SMS gateway key and the mailbox credentials,
so allow only administrators:

```php
FinisterrePlugin::make()
    ->userCanConfigureFinisterre(fn() => auth()->user()?->hasRole(RoleEnum::Admin)),
```

Values are stored in the database and take precedence over `config/finisterre.php` at runtime, so admins can change them
without a deploy. Saving a change runs `queue:restart`, since queue workers read the settings only when they start; like
on a deploy, the workers need a process manager (Supervisor, Horizon) to come back up. The page covers:

- **General** — active environments, the Filament panel slug, and whether tasks are excluded from global search.
- **Tasks** — statuses to hide from the board, and the fallback user notified when a task has no assignee.
- **Assignable users filter** — column/value used to limit who can be assigned tasks (e.g. `role` = `admin`).
- **Subtasks** — whether to notify the assignee of checklist changes, and how long to group them for.
- **Comments** — whether to show avatars, and the heroicons used for the comment actions.
- **SMS** — enable/disable and credentials for SMS notifications (see [SMS notifications](#sms-notifications)).
- **Reply by email** — turn replies to task emails into comments (see [Reply by email](#reply-by-email)).

## Global search

The package's Filament resources stay out of the panel's global search, so tasks don't dilute the results of the host
application's own resources. If you want tasks to show up there, untick **Exclude tasks from global search** in the
[settings page](#settings-page), or set the config key to `false`:

```php
// config/finisterre.php
'exclude_from_global_search' => false,
```

## Subtask notifications

When somebody other than the assignee adds, renames, ticks or deletes one of a task's
subtasks, the assignee gets an email and an in-app notification. Edits are **grouped**: the
first change starts a five-minute window, and everything done inside it arrives as a single
digest rather than one message per subtask.

The digest reports the **net change** over the window, not each keystroke, because it works
by diffing a snapshot taken when the window opened against the checklist as it stands when
the digest is built. So a subtask that was added and then deleted, a tick that was undone,
and a rename that was reverted are all simply absent — there is nothing to report.

Both settings live on the settings page, and in `config/finisterre.php`:

```php
'subtasks' => [
    'notify'                     => true,
    'notification_delay_minutes' => 5,
    'mute_minutes'               => 60,
],
```

No extra tables are involved: the snapshot rides along in the queued job's payload.

**Grouping needs a queue worker and a shared, lock-capable cache store.** The window is held
open by a unique-job lock on the default cache store, and the digest itself is a delayed job:

| Host setup | Result |
|---|---|
| `redis`, `memcached`, `database` or `dynamodb` cache, plus `queue:work` | Grouping works as described |
| `file` cache on a single server | Works; on a multi-server deploy each server keeps its own window |
| `CACHE_STORE=array` | The lock is per-PHP-process, so grouping silently does nothing |
| `QUEUE_CONNECTION=sync` | The delay is ignored and the job runs inline — one email per change |

Two things worth knowing. Only a non-assignee edit *opens* a window; once one is open, the
diff covers the whole checklist, so an edit the assignee makes themselves during that window
is reported to them along with the rest. And seeders or bulk imports that create subtasks
would otherwise trigger digests — set `finisterre.subtasks.notify` to `false`, or wrap the
import in `FinisterreSubtask::withoutEvents(fn () => ...)`.

### Muting a checklist

To rework a checklist without the assignee hearing about every step, click **Mute notifications** under
the subtasks. For `mute_minutes` (one hour by default, config only) no digest is sent for that task,
whoever edits it. A digest that was already waiting is dropped as well, so recent changes that had not
been notified yet go with it, and lifting the mute early does not bring the muted changes back: the next
edit after the mute starts a new window from the checklist as it stands then. The link shows until
when the mute lasts, and clicking it again lifts it. It is only offered when an edit would notify
somebody, so not to the assignee on their own task.

The mute is kept in the default cache store, so the web servers and the queue workers have to share
it, as the grouping above already requires.

## Export as markdown

**Export as markdown**, at the top of the board, downloads several tasks as a ZIP: a `tasks.md` with
each task as "Copy as markdown" on the task page writes it (details, description, subtasks, attachments
and comments), and an `assets/` folder with their attachments and the images of their descriptions and
comments, which the markdown links by relative path. Use it to size up the pending work, or hand a
whole project to an assistant.

Its modal lists the tasks on the board that you can see, archived ones left out, narrowed by the
statuses picked at its top: the unfinished ones to begin with, each with its number of tasks. Every task
of those statuses is ticked, and you can untick some or search them; pick every status to export the
whole project. Like the copy of a single task, it is offered only to
users who can configure Finisterre.

The ZIP is built in `storage/app/finisterre-exports` and downloaded once through a signed link that
lasts ten minutes, then deleted. Exports nobody downloaded are cleared when the next one is built, after
a day. Building it needs PHP's `zip` extension.

## Reply by email

When it's on, replying to any task email adds the reply as a **comment** on the task, written by the user whose address
sent it. The quoted email below the reply is cut off, the HTML is sanitized, and the task's followers are notified
(never the person who replied). Replies from addresses that belong neither to an assignable user who may comment on the
task nor to an active follower of it, out-of-office replies and bounces are skipped and logged, and the same email is
never imported twice.

The `From` header of an email can be forged, so a reply is also skipped when the `Authentication-Results` header the
receiving mail server added says it failed DMARC, or, for a domain without DMARC, passed neither SPF nor DKIM. A mailbox
that adds no `Authentication-Results` can't be checked this way, and its replies are taken at their word.

Turn it on in the **Reply by email** section of the [settings page](#settings-page) (or under `mail.inbound` in
`config/finisterre.php`) and set the **reply address**: every task email gets it as its `Reply-To`, so it has to land in
the mailbox the driver reads. Task emails then open with a *reply above this line* marker.

A reply finds its task through the `In-Reply-To` header mail clients add: every task email is sent with a `Message-ID`
that carries the task id, signed with the app key so it can't be pointed at another task. This works with any mailbox.
If your mail service rewrites the `Message-ID` (Amazon SES does), turn on **plus addressing** as well, and the signed
task also goes in the reply address (`tasks+12-3f9a…@example.com`); only do that if the mailbox accepts plus addresses.

**Two drivers** fetch the replies:

| Driver | Use it when | Setup |
|---|---|---|
| `imap` | The replies land in an ordinary mailbox (your hosting's email, Gmail, Office 365…) | `composer require webklex/php-imap`, fill in the IMAP host and credentials. `finisterre:fetch-emails` runs every minute from the scheduler (so `schedule:run` has to be in cron) and handles the unread messages. |
| `resend` | You receive email with [Resend](https://resend.com/docs/dashboard/receiving/introduction) | Point the MX of a (sub)domain at Resend and use an address on it as the reply address. Add a webhook for `email.received` pointing at `https://your-app/finisterre/inbound/resend` (the settings page shows it), and fill in its signing secret. The API key defaults to `services.resend.key`. |

Attachments and inline images of a reply are not imported yet; only its text and formatting are.

## Displaying a user's full name

`finisterre.authenticatable_attribute` accepts either a single column (default `'name'`) or an array of columns to
concatenate for display:

```php
'authenticatable_attribute' => ['name', 'lastname'],
```

With an array, the package shows `"John Doe"` in every user-facing select (task assignee, filter, kanban, comment notify
list) and uses `CONCAT_WS(' ', ...)` for SQL-level selects. Columns must exist on the `users` table.

## Kanban ordering

The kanban board (powered by [flowforge](https://github.com/relaticle/flowforge)) stores each
card's position in the `order_column`, which is an **integer**. Cards within a column are kept as
`10, 20, 30, …`.

Flowforge's default algorithm computes positions as the decimal midpoint between two cards plus
random jitter, which fills `order_column` with long decimals like `63821.3847291500`. To keep the
value a clean integer, `TasksKanbanBoard` overrides flowforge's `calculateAndUpdatePosition()` and
renumbers the whole target column sequentially on every move. No vendor files are patched, so the
behavior survives `composer update`.

If you are upgrading an existing install whose `order_column` is still a decimal, publish and run
the conversion migration. It renumbers each status column to clean `10, 20, 30, …` integers and
changes the column type to `unsignedInteger`:

```bash
php artisan vendor:publish --tag="finisterre-migrations"
php artisan migrate
```

Notifications follow the move semantics:

- **Reordering a card within the same column** only changes `order_column` and does **not** notify
  the assignee.
- **Moving a card to a different column** changes its status and **does** notify the assignee
  (unless the new status is "Done").

## SMS notifications

Using smsarena.es as provider.
By default, only notifies tasks on creation with priority TaskPriorityEnum::Urgent
That can be changed in the config file

Add to your .env file the following:

```
# Finisterre
FINISTERRE_SMS_ENABLED=false
FINISTERRE_SMS_AUTH_KEY=CHANGE
FINISTERRE_SMS_SENDER=CHANGE
FINISTERRE_SMS_NOTIFY_TO=CHANGE
```

## Reporting issues from your own models

Any model in your app can let users open a Finisterre task against a specific record. The task stores a polymorphic
`subject` pointing back to that record, and the task form shows a link to it.

First publish and run the migration that adds the `subject` columns to the tasks table:

```bash
php artisan vendor:publish --tag="finisterre-migrations"
php artisan migrate
```

Make the model implement `FinisterreReportable`. The `InteractsWithFinisterreReports` trait provides sensible defaults (
a `ClassName (#id)` label and a link inferred from the model's Filament resource edit/view page):

```php
use Arzcode\Finisterre\Contracts\FinisterreReportable;
use Arzcode\Finisterre\Traits\InteractsWithFinisterreReports;

class Order extends Model implements FinisterreReportable
{
    use InteractsWithFinisterreReports;
}
```

Override either method to customise the label or link:

```php
public function getFinisterreReportLabel(): string
{
    return "Order {$this->reference}";
}

public function getFinisterreReportUrl(): ?string
{
    return route('orders.show', $this);
}
```

Then add `ReportIssueAction` wherever the record is available (a resource page, table row, infolist, etc.). It opens a
modal asking for a title, description and attachments (images, PDF, and videos up to 3&nbsp;MB), and associates the
created task with the record:

```php
use Arzcode\Finisterre\Filament\Actions\ReportIssueAction;

ReportIssueAction::make();
```

## Who can report an issue

`ReportIssueAction` has no role check of its own: it is a regular Filament action, so it is shown wherever you put it
and to whoever can see that page. To limit it, use the action's own methods:

```php
ReportIssueAction::make()
    ->visible(fn() => auth()->user()?->hasRole(RoleEnum::Editor));
```

The task a report creates belongs to the person who sent it. A user limited with `userCanViewOnlyTheirTasks()` sees
those tasks in the *Tasks* list, and nobody else's. The description they type is plain text: it is escaped and its line
breaks are kept.

## Development

The package ships raw CSS (`resources/css/app.css`) with no Tailwind build — utility classes in the views are compiled
by the host application's theme via the `@source` lines above. There is no JavaScript build step. Run
`php artisan filament:assets` in the host application to publish the package's assets.

## Testing

```bash
composer test
```

### Pre-push hook

`composer ci:check` runs everything CI runs: a Rector dry run, Pint in check mode, PHPStan and the test suite. A tracked
`.githooks/pre-push` runs it before every push so a red build never leaves your machine, and `composer install`
points this clone at it (`core.hooksPath` is per clone and cannot be committed, so it is set from
`.githooks/install.php`).

```bash
composer ci:check                  # run the checks yourself
git config --get core.hooksPath    # should print .githooks
git push --no-verify               # skip the hook in an emergency
```

Pushing from a Git GUI rather than a terminal? It starts the hook without your shell profile, so if `composer`
is somewhere unusual, add that location to the `PATH` line at the top of `.githooks/pre-push`.
