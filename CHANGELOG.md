# Changelog

All notable changes to `finisterre` will be documented in this file.

## 4.26.0 - 2026-12-25

- A text message the SMS gateway refuses (a wrong key, say) is reported as an exception with the gateway's reason,
  never with the key. smsarena answers those with a 200, so they were lost without a trace.
- A new task with a priority that texts sends its text message also when it is assigned to whoever creates it, or to
  nobody. It only went out along with the assignee's email.
- The SMS key is saved without the spaces around it, and the browser is asked not to fill the field with a saved
  password, which would replace the key.

## 4.25.0 - 2026-12-17

- "Mark as unread" on the task page and its edit page brings back the blue dot on the task's card, only for you, and
  returns to the board. Opening the task clears the dot again.
- The board's "Export as markdown" button is now called "Export as md".

## 4.24.0 - 2026-12-14

- The board's text search looks in the comments too: each word typed can be in the title, the description or a comment
  of the task. A scheduled comment is only searched for its author until it is sent.
- The board's "Create task" button has a plus icon. On a phone, where the header buttons show only their icons, it was
  an empty green pill.

## 4.23.0 - 2026-12-14

- Users limited by `userCanViewOnlyTheirTasks()` see the subtasks of the tasks they follow on the task page, to read
  only. The panel was hidden from them even when they followed the task.
- Whoever a task is assigned to can manage its subtasks, also when they are limited by `userCanViewOnlyTheirTasks()`.
- `FinisterrePlugin::make()->followersCanManageSubtasks()` lets the followers of a task manage its subtasks too. It is
  off by default and takes a boolean or a closure.

## 4.22.0 - 2026-12-11

- The board's text search finds tasks whose title or description contains every word typed, in any order, instead of
  the exact phrase. On PostgreSQL it ignores accents too, so "cafe" finds "Café": this needs the `unaccent`
  extension, which a migration creates. **Run `php artisan migrate`.** When the database role is not allowed to create
  it, the migration logs a warning saying how to turn it on, and the search keeps ignoring only the case.
- The text search field has a button to clear it.
- A new task shows first in its column on the board, instead of wherever its empty position happened to sort. Issues
  reported with the report action go first too. A task created with a position of its own keeps it.

## 4.21.0 - 2026-12-07

- A "Mute notifications" link under a task's subtasks stops the assignee from being emailed about checklist
  changes for an hour (`finisterre.subtasks.mute_minutes`), so a checklist can be reworked without a digest of every
  step. A digest already waiting for that task is dropped too, and lifting the mute early does not bring the muted
  changes back. The link shows until when the mute lasts, and clicking it again lifts it.
- "Export as markdown" at the top of the board downloads the tasks you pick as a ZIP: a `tasks.md` with their
  details, description, subtasks and comments, and an `assets` folder with their attachments and images, linked from
  the markdown. The tasks are narrowed by status, the unfinished ones to begin with, and every task listed is ticked:
  pick every status to take the whole project, to size up the pending work or hand it to an assistant. Offered to users who can configure Finisterre. **Needs PHP's `zip`
  extension.**

## 4.20.1 - 2026-12-05

- On a phone the buttons at the top of the board show only their icons, so they fit in one row.
- In Spotlight (pxlrbt/filament-spotlight) the board is offered as "Tasks" to those who can open it, and the task
  table only to those who have it in the sidebar instead of the board. The table and create commands now read
  "Tasks / List" and "Tasks / Create" instead of their class names.

## 4.20.0 - 2026-12-02

- The create task form now has a subtasks section at the bottom, so a task can be created with its checklist.
  Pressing Enter in a subtask adds a new one right below it instead of submitting the form, and does nothing in an
  empty one. Reporters don't see it. The email
  about the new task lists its subtasks, and they don't trigger a separate subtask changes notification.
- The edit task form shows the task's subtasks too, saved as you change them like on the task page.
- The copy as markdown button is no longer shown on the edit task form, only on the task page.
- The attachments and subtasks badges of the task page show a plus after their count, so they read as buttons.
- The task page's edit button is now labelled "Edit or attach".
- The delete button of the edit task form sits at the right of the page, as on the task page.
- On a touch screen a board card drags only after a long press, so swiping scrolls the board and its columns
  instead of moving the card to another column.
- A task with many subtasks no longer jumps back up while you scroll it on a phone.

## 4.19.2 - 2026-11-25

- A long subtask title now wraps onto further lines instead of being cut off at the edge of its field. Line breaks
  pasted into a title are joined into a single line when it is saved.

## 4.19.1 - 2026-11-25

- A panel notification for a comment with a long word or path no longer pushes its close button out of view: the
  text now wraps. Run `php artisan filament:assets` to publish the updated styles.

## 4.19.0 - 2026-11-25

- The panel notification about subtask changes now lists them one per line, each cut to a single line, and shows
  only the first five with a count of the rest. The email still lists every change.
- Subtask changes are now grouped over 30 minutes by default instead of 5, so a checklist filled in one sitting
  sends a single notification. Existing installations keep their stored value: change it in the settings page.
- The task history in notification emails no longer shows empty entries (a description or comment saved from an
  empty editor) as a box with only the author and date.

## 4.18.0 - 2026-11-19

- The task history in notification emails now folds: the latest entry is shown in full and the older ones collapse
  into a line with their author, date and first words, which opens on click. Email clients that don't support it
  (Gmail, Outlook) keep showing every entry expanded.

## 4.17.0 - 2026-11-12

- "Copy as markdown" now links the images in the description and comments, and the attachments, through signed URLs
  that open the file without logging in for 10 minutes. A coding assistant the task is pasted into can now see the
  screenshots, which it could not reach behind the panel's login. Only the task's own files get a link, and an image
  from another site keeps its URL. The "copied" message says how long the links last.

## 4.16.2 - 2026-11-12

- The tasks item in the navigation now stays highlighted while viewing, editing or creating a task, not only on the
  board.

## 4.16.1 - 2026-11-06

- The email of a new comment, and the one telling the author a scheduled comment was sent, no longer fail in the
  queue when an earlier job left a user signed in in the worker (a Filament export does) and that user only sees the
  tasks they follow. The task is now loaded whoever is signed in.

## 4.16.0 - 2026-11-06

- The settings page has an "Export tasks" button that downloads every task as a CSV file: id, title, status,
  priority, archived, assignee, created, completed and due dates, number of comments and tags. It includes the tasks
  the person downloading it does not see on the board, and it is only there for those who can configure Finisterre.
  It is meant for reports about the project made outside the panel.
- The task page has a "Copy as markdown" button, for those who can configure Finisterre, that copies the task to the
  clipboard as markdown: its link, status, priority, assignee, tags and dates, the description, the subtasks as a
  checklist, the names of the attachments and the comments with their author and date. It is meant to be pasted into
  a coding assistant such as Claude Code, to work on the task. Adds the `league/html-to-markdown` dependency.

## 4.15.0 - 2026-11-02

- The text message is now also sent when an existing task is raised to one of the priorities selected in the SMS
  settings (a low task bumped to urgent, for example), not only when the task is created with it. It goes to the
  configured number whoever raised the task, the assignee included, and also for a task without an assignee. It
  reads "[Urgent] task … Priority changed from Low", so it is not taken for a new task. Moving a task between two
  selected priorities, or lowering it, sends nothing.

## 4.14.2 - 2026-10-27

- Fixed: saving the settings page failed with a server error after upgrading from a version without the "archive done
  tasks after" setting (`MissingSettings … auto_archive_after_days`). Saving now creates the stored row of any setting
  a newer version added, with its default.

## 4.14.1 - 2026-10-26

- Internal: the kanban board sets a moved card's column and position one attribute at a time, so static analysis
  passes with Laravel 13.38 and Larastan 3.13.2. No change in behaviour.

## 4.14.0 - 2026-10-26

- **Requires Laravel 12.8 or newer.** Tasks no longer load their tags with every query: the board, the task page and
  the emails load them where they are shown, and in a list of tasks a relation read from one of them (the tags in your
  own table or export) is loaded for the whole list in one query, which needs Laravel 12.8's relation autoloading.
- Followers can now be picked while creating a task, next to the priority, assignee and tags. Everyone picked gets
  the same "new task" email and panel notification as the assignee, except you and the assignee, who follow the task
  anyway. The text message for urgent tasks is still sent once, with the assignee's notification. The host's
  `modifyFollowersQueryUsing()` limits who can be picked here too.
- **BREAKING:** the settings page is closed to everybody until you allow someone. `userCanConfigureFinisterre()` used
  to default to open for every user of the panel, and the page holds the SMS gateway key and the mailbox credentials.
  Allow your administrators in your panel provider: `FinisterrePlugin::make()->userCanConfigureFinisterre(fn() => auth()->user()?->hasRole('admin'))`.
- **Run `php artisan migrate`.** The SMS gateway key is now stored encrypted like the other secrets; the migration
  encrypts the one already stored (it is also done the first time the settings load, if the migration is not run yet).
  Another migration sanitizes the descriptions and comments already stored (see below).
- The SMS API URL must be an https address on the public internet. One pointing at this server, a private network or
  the cloud metadata service is refused on the settings page, and no text message (and no key) is sent to it. The
  request goes to the addresses that were checked and does not follow redirects: a gateway that answers with one is
  reported, so update the URL to where it now points.
- Descriptions and comments are sanitized when they are saved, whatever saves them (the editor, an email reply, a
  command), so a script or an event handler in one no longer runs in the panel, in an email or in a panel notification.
  The migration cleans the ones saved before. The text typed into *Report an issue* is escaped, with its line breaks kept.
- Editing a comment only works on a comment of the task on screen that the user can see and may update, and no longer
  fails when the user cannot schedule comments.
- A task page address that is not a number, such as `/finisterre-tasks/settings`, answers 404 instead of a 500 on PostgreSQL.
- Tasks created from a command, a job or the scheduler now get their status, creator, fallback assignee, followers,
  notifications and `completed_at` like the ones created in the panel.
- Scheduled comments are delivered once even with several servers or an overlapping run (the schedules use
  `onOneServer()`, so the host's cache must be shared), and one recipient whose notification fails is reported without
  everybody being notified again every minute. A comment whose delivery fails before anybody was notified is tried
  again on the next run instead of being marked as sent.
- Saving a task several times in a request sends one email to the assignee listing the changes of all the saves.
- The people pickers (the assignee and the followers on the create form and the task page, the people a comment
  notifies and the fallback user on the settings page) show everybody as buttons while there are fewer than 6 people
  to pick from, and a select you can type in to filter after. The task page's assignee badge opens one of these
  instead of a dropdown with one entry per user. The assignee filter on the board lists the users with tasks without
  loading every task. Picking somebody who can no longer be assigned shows an error instead of closing the field
  without a change. **Removed:** the unused `filter-tasks` Livewire component.
- The checks for columns a host may not have yet (such as `active` on the users) are asked once per request instead
  of on every query and render, and asked again after `php artisan migrate`.
- A reply by email is checked on the guard in `finisterre.guard`, not on the application's default one.
- `composer serve` works: the workbench panel registers the plugin and `testbench.yaml` is committed.
- The text message about a new task is its own queued notification, `TaskSmsNotification`, sent with the assignee's
  `TaskNotification`, which only sends the email now.
- The task page's assignee and followers badges are now the `QuickAssigneeAction` and `QuickFollowersAction` classes
  in `Filament\Actions`, next to the other actions of the package. Their names (`quick_assignee`, `quick_followers`)
  are unchanged.

## 4.13.2 - 2026-10-14

- The "Notify" and "Schedule for" labels under the comment box stay on one line again. Their explanations, which
  squeezed each label down to one word per line at any screen width, now sit below the label.

## 4.13.1 - 2026-10-14

- Same code as 4.13.0.

## 4.13.0 - 2026-10-14

- Done tasks can now be archived automatically once nobody has changed or commented on them for a number of days.
  It is off until you set the number of days under *Tasks* on the settings page. The archiving runs once a day from
  the new `finisterre:archive-done-tasks` command, through Laravel's scheduler. A task you unarchive starts counting
  again, so it is not archived back the next night.
- New board filter *Only with changes for me*: it leaves on the board just the tasks showing you the blue "changed"
  dot, the ones with something new since you last opened them. It is reset with the other filters and counted on the
  Filters button on a phone.
- The comment you are writing is kept in the browser until it is saved. If sending it fails (the session expired, or
  the site was down for a deploy) and you reload the page, the text is back in the comment box instead of lost. Each
  user and task keep their own draft, and it is dropped once the comment is saved or the box is emptied.
- Deleting a comment asks for confirmation first. The trash icon sat right next to the edit one and deleted the
  comment on the first click, with no way to get it back.
- The button that removes someone from "Notify" under the comment box sits on the top right corner of their avatar
  again, even with a Filament theme that hasn't been rebuilt.
- On the task page, the followers badge now comes after "Created by", so the assignee and the creator read together.

## 4.12.2 - 2026-10-13

- Avatar images now carry their own size limit. With a Filament theme built before the followers were added, the
  circles had no size and a follower's avatar showed at the full size of its file, under the comment box and on the
  board cards. Rebuilding the theme (`npm run build`) is still what gives them their proper look.

## 4.12.1 - 2026-10-13

- The followers badge of the task page was taller than the badges next to it, and its avatars carried a white ring
  that stood out against the badge. The avatars are now the size of the badge's icon and only show a gap where two of
  them overlap. Rebuild your Filament theme (`npm run build`) to pick up the new classes.

## 4.12.0 - 2026-10-11

- **Followers**: every task has followers, the people notified of its new comments. The creator and the assignee follow
  a task from the start (existing tasks get theirs when you upgrade), a new assignee joins them, and anybody else is
  added or removed by clicking the stack of follower avatars in the badge strip of the task page, next to the assignee.
  Any active user can be added; narrow that with `FinisterrePlugin::make()->modifyFollowersQueryUsing(fn(Builder $query) => …)` when your users
  table also holds people who should not be offered. See *Followers* in the README.
  **Run `php artisan migrate` after upgrading** to create the `finisterre_task_followers` table. Until then nobody can
  be added, comments go to the task's creator and assignee, and those two count as its followers. Comments scheduled
  before the upgrade with nobody picked still go to the assignee when they are due.
- A new comment is notified to all the followers of the task except the person writing it, where it used to preselect
  the creator only. They show as avatars under the comment box, in place of the *Notify to* select: remove one to leave
  them out of that comment, or add somebody with the plus button after them, who then follows the task too (the button
  goes away when nobody is left to add). Removing every avatar notifies nobody; an empty list no longer falls back to
  the assignee.
- A follower who cannot see all tasks can now open the tasks they follow, to read them and comment, but not to edit
  them: no quick actions, no edit page, no archiving. That goes for users limited by `userCanViewOnlyTheirTasks()`, who
  keep full access to the tasks they created, and for users with neither permission, who get the task list in the
  navigation once they follow a task. Whoever a task is assigned to keeps editing it, whatever they can see otherwise.
  Only users who may edit a task can add followers to it. If you replaced
  `finisterre.model_policy` with your own policy, give its `view` and `update` the same rules
  (`Arzcode\Finisterre\Support\TaskAccess`).
- Users with neither `userCanViewAllTasks()` nor `userCanViewOnlyTheirTasks()` could open any task whose address they
  knew. They now only get the tasks they follow.
- Reply by email notifies the followers of the task, and accepts the reply of an active follower even when they are
  outside the assignable users, so somebody a task was shared with can answer its emails. A sender who cannot see all
  tasks only comments by email on a task they follow, as in the panel.
- **Upgrading no longer needs `finisterre:update` to keep the panel working.** A version that added a setting used to
  answer every Finisterre page with a 403 until the command had run, because the settings refused to load without the
  new row. The missing settings are now stored with their defaults the first time the application boots. New
  migrations, starting with the followers table, are loaded by the package instead of published, so the `migrate` of
  an ordinary deploy applies them. `finisterre:update` is still there for the Filament assets, the theme's `@source`
  lines, the private attachments disk and the migrations of earlier versions.
- Users allowed to configure Finisterre see an *Update pending* button on the board while a migration of the package
  has not run. It opens the settings page, which lists what is pending and applies it with one click: Finisterre's own
  migrations and settings only, nothing is published into the application or built.
- Kanban cards show the followers of the task tucked in behind the assignee, where only the creator used to be: the
  first three, then how many more there are.
- The task page is lighter. The subtasks panel only shows when the task has subtasks; on a task without any, a new
  badge next to the attachments one, with the done/total count, brings it up and puts it away. The breadcrumbs are gone
  from the task page and its edit form, where they only repeated the navigation and the title, and the *Edit*,
  *Archive* and *Delete* buttons carry an icon. A task without a description no longer shows an empty box for it.
- New Tailwind classes in the task page, the comment box and the settings page: run `npm run build` in your
  application.

## 4.11.1 - 2026-10-08

- The closures of the published migrations declare their `void` return type, so a host application's Rector no longer
  flags them (`AddClosureVoidReturnTypeWhereNoReturnRector`). Migrations that are already published are not rewritten:
  let Rector fix those once in your project.

## 4.11.0 - 2026-10-02

- The email of a new task names its attachments, in a line under the description (*Attachments (2): report.pdf,
  photo.png*). The files themselves are not sent with the email: the button opens the task, where they are.
- Comments made from a reply by email are cleaned of what mail clients leave around the words. The indented, empty
  signature block of Proton Mail showed up as `</div>` code lines in the notification emails, and replies from Fastmail
  kept the *On … wrote:* line at their end. Trailing blank lines are dropped too.

## 4.10.1 - 2026-10-01

- Reply by email no longer skips genuine replies as spoofed (*sender failed SPF, DKIM or DMARC* in the log) on mailboxes
  that spread their verdict over several `Authentication-Results` headers, as Fastmail does: only the topmost header was
  read, and it held neither SPF, DKIM nor DMARC. Every header written by the receiving server now counts; the ones a
  sender adds under another server's name are still ignored.
- The settings page no longer accepts a board URL slug that another page already uses, which left the board without a
  route and so out of the navigation menu. That includes Finisterre's own pages: `finisterre-tasks` (the task list) and
  `finisterre-settings`. The installer's slug prompt now warns about those two as well.
- Changing the board URL slug from the settings page clears the route cache (`route:clear`), so the new address works
  straight away on a site that caches its routes. The routes stay uncached until your next `route:cache` or
  `optimize`.
- Saving a change in the settings page restarts the queue workers (`queue:restart`). They read the settings once, when
  they start, so until now a task email sent after turning on reply by email still went out without its `Reply-To`, and
  any other setting changed from the page was ignored by the emails until the workers were restarted by hand. As with
  any `queue:restart`, the workers need a process manager (Supervisor, Horizon) to come back up.
- The *reply above this line* marker of task emails moved from inside the card to the very top of the email, above the
  logo, with a dashed rule under it: in a reply it now sits right below what you are writing.

## 4.10.0 - 2026-10-01

- **Reply by email**: replying to a task email adds the reply as a comment on the task, written by the user whose
  address sent it, with the quoted email cut off and the HTML sanitized. The task's creator and assignee are notified,
  never the person replying; replies from unknown addresses, out-of-office replies and bounces are skipped, and an email
  is never imported twice. A reply finds its task through a `Message-ID` signed with the app key that every task email
  now carries (and, optionally, through a plus-addressed `Reply-To`). Two drivers: `imap` polls a mailbox every minute
  with the new `finisterre:fetch-emails` command (needs `composer require webklex/php-imap`), and `resend` takes
  Resend's `email.received` webhook at `/finisterre/inbound/resend`. Set it up in the new *Reply by email* section of
  the settings page or under `mail.inbound` in the config; see the README. New dependency: `symfony/html-sanitizer`.
  **Run `php artisan finisterre:update` after upgrading** to add the `email_message_id` column to the comments and seed
  the new settings; until then Finisterre stays inactive.
- Reply by email is stricter about who can reply: the sender has to be an assignable user (so inactive or filtered-out
  users are skipped) and pass the comment policy's `create`, and a reply whose `Authentication-Results` shows it failed
  DMARC, or passed neither SPF nor DKIM, is skipped as spoofed. The same email arriving twice at once (a Resend retry,
  or a fetch overlapping a webhook) no longer becomes two comments. Plain text replies that start with a `>` quoted line
  or mention a "From:"/"De:" line are no longer cut to nothing. The settings page no longer sends the stored IMAP
  password, Resend API key, webhook secret or SMS key to the browser; their fields stay blank and keep the stored value
  unless you type a new one.

## 4.9.2 - 2026-10-01

- Comments in the task's comment list show their headings, bullet and numbered lists again, as they look in the editor
  and in the notification email. The list relied on Tailwind's typography `prose` class, which Filament themes no
  longer include; it now uses Filament's own `fi-prose`.
- Headings written in a comment or description stand out in the emails: H2 is now 18px and H3 16px (they were 16px and
  14px, the same size as the body text or smaller), both in the theme's heading colour. The email's greeting goes from
  18px to 20px so it stays the largest heading.
- Static analysis raised to PHPStan level 10. Config values, form state and webhook payloads are now read through typed
  accessors, so a malformed value falls back to its default instead of erroring. The users offered in a comment's
  "notify" list now come from the same `assignableUsers` scope as the assignee picker, and a `finisterre.authenticatable`
  that isn't an Eloquent model fails with a clear message.

## 4.9.1 - 2026-09-28

- The task page now shows **who created the task** as a badge next to the assignee, and the creation date with how
  long ago it was last updated at the top right, beside the badges, instead of under the description.

## 4.9.0 - 2026-09-28

- Fixed the **task changes email listing raw column names and values** (`status: doing`, `order_column: 10`). Fields
  now use their translated labels, and statuses, priorities, users, dates and yes/no show readable values in the
  application's language. Board positions, card images and the linked record are left out, and the description is listed
  without dumping its rich text.
- Finisterre emails now show the **panel's brand logo** in the header when the panel has one set as an image URL, and
  keep the application name otherwise.
- The task and comment emails now include the **task history**: the description and the visible comments, newest
  first, each in its own card with its author and date. A new task's email leaves out the description it already
  shows, and a comment's email leaves out that comment and anything newer. The new *Task history entries* setting (in
  the new *Email notifications* section of the settings page, or `mail.history_entries` in the config) limits it to the
  latest entries: empty includes the whole history, 0 leaves it out. **Run `php artisan finisterre:update` after
  upgrading** to seed the new setting; until then Finisterre stays inactive.
- Every email about a task now carries the same `In-Reply-To`/`References` thread root, so mail clients that thread by
  headers group a task's emails into one conversation, and asks auto-responders not to answer them.

## 4.8.3 - 2026-09-22

- Fixed the **last card of a long board column being out of reach**. The board was sized to the screen as if nothing sat
  above it, so the filters pushed its bottom off the screen, and scrolling a column never moved the page. The board now
  takes exactly the height left below the filters and adjusts when they load, fold away on a phone or the window
  resizes, so each column scrolls to its end and the board's sideways scrollbar stays visible. On very short screens it
  keeps a minimum height and the page scrolls.
- Fixed **assigning a task or commenting failing with *relation "notifications" does not exist*** in applications that
  had never sent a database notification. Finisterre notifies users in the panel through Filament database
  notifications, which need Laravel's `notifications` table. `finisterre:install` and `finisterre:update` now check for
  it next to the tags and media tables, and publish a migration when it is missing (`finisterre:update --check` reports
  it). The migration stores `data` as `json` instead of Laravel's `text`, because Filament's notification bell reads
  that column with JSON operators, and PostgreSQL only allows them on json columns.

## 4.8.1 - 2026-09-16

- Fixed the **board failing with *The attribute [id] either does not exist or was not retrieved for
  model [FinisterreTask]*** in applications that enable `Model::shouldBeStrict()`. The query 4.8.0 added to collect the
  card users selected only the assignee and creator columns, yet still built task models and their eager loads, which
  need the id. The test suite now runs in strict mode, so a column that isn't selected or a lazy load fails the tests
  too.
- A **scheduled comment now takes its place in the timeline by its scheduled time**, the time it already showed, instead
  of by when it was written. A reply posted while the comment was waiting to be published no longer ends up above it
  with an earlier time.

## 4.8.0 - 2026-09-14

- An **image pasted into the description or a comment can now be the card image**. On the task page, hovering (or
  tapping) such an image shows the same star the attachments list has; clicking it copies the image into the task's
  attachments and makes that copy the card image, so its thumbnail, repositioning and private serving work exactly as
  for any attachment. Picking the same image again reuses the copy rather than attaching it twice, and its star shows
  filled while it is the card image — clicking it then removes the card image. Only images the task's own description or
  visible comments load are accepted, and on a private disk only the ones the task owns (`editor_files`). Applications
  compiling the package's views need a fresh `npm run build`.
- On the task page the **attachments now sit below the description card** instead of inside it, with thumbnails 20%
  larger, and the created by / created / updated dates moved up to their right, above the subtasks. The comments heading
  is now as large as the subtasks one, and the line above it is gray.
- Fixed the **N+1 on the task page's comments for hosts that keep user avatars in a media library**
  (`Model: App\Models\FilamentUser => Relation: App\Models\Media`). Each comment's creator read its avatar's media
  relation on its own; the creators now come with it eager-loaded when the host's user model has one, the way the board
  already loads them.
- Fixed **saving any file from a panel that doesn't carry the plugin** failing with *Plugin [finisterre] is not
  registered for panel [...]*. Since 4.7.0 the card image observer looks at every media file the application saves,
  which boots the task model wherever that happens, and the model resolved the plugin on boot to decide whether to limit
  users to their own tasks. That decision is now taken each time tasks are queried, and outside a panel with the plugin
  nobody is limited.

## 4.7.3 - 2026-09-14

- Board cards now show **both the creation and the last update date** in their footer, in the space the update date
  alone used to take: the creation date as a short date (`12 sep`, with the year only when it isn't the current one) and
  the update as a short relative time (`3h`, `2d`), each behind its own icon. Hovering them shows both in full. A task
  never edited since it was created shows the creation date alone.

## 4.7.2 - 2026-09-14

- **The release that actually ships the 4.7.1 changes below**: the `relaticle/flowforge` 4.0.15 requirement and the
  Rector pass. The 4.7.1 tag was placed on the same commit as 4.7.0, so it contains neither — install 4.7.2 or newer to
  get them.

## 4.7.1 - 2026-09-14

- **Requires `relaticle/flowforge` 4.0.15 or newer.** The board card view calls `Board::resolveCardAction()`, which
  earlier 4.0 releases don't have, so installing against them broke every board with *Method resolveCardAction does not
  exist*.
- Every published migration's `up()` now declares its `: void` return, so **Rector no longer flags the migrations** an
  application publishes from the package. The rest of the code went through the same Rector rules too (first-class
  callables, `::class` constants, imported names, `casts()` methods on the models), with no change in behaviour. Rector
  is now a dev dependency with its own `rector.php`: `composer rector` applies it and `composer ci:check` fails when it
  has changes left to make.

## 4.7.0 - 2026-09-11

- Tasks now carry a **card image**, the way Frello and Trello do: one of a task's attachments is shown full-bleed across
  the top of its kanban card, so a screenshot or a photo identifies the task without reading it. The first image
  attached to a task becomes its card image on its own, and the same picture heads the task page and fills a new first
  column of the tasks table.
- The card image is **changed and removed from the task page**: every image in the attachments list carries a star — the
  current card image keeps its star on show, the others reveal one on hover or keyboard focus. Clicking the filled star
  takes the card image away and leaves it away: a task is allowed to have none, and the automatic pick only ever fires
  on a task's very first image, so attaching more attachments never quietly puts one back. Deleting the attachment
  behind a card image clears it too.
- The card image can be **dragged into place**, the way Notion's page covers are: **Reposition** on the task page
  banner, drag the picture up or down, **Save position**. The position is stored on the attachment itself, so switching
  the card image to another picture and back finds it where it was left, and the board card crops at the same spot. A
  picture no taller than the banner has nothing hidden to reveal and offers no button.
- Card images on the board and in the table are served from a **new `finisterre-card` conversion**, scaled to 600px wide
  rather than the original file, so a board of photos is not a column of full-size downloads. It is not cropped, since
  the crop happens in the browser at the dragged position. The banner on the task page is several cards wide and uses
  the original, so it stays sharp. It is generated after the response instead of on a queue, so no worker is needed and
  a file whose contents do not match its extension can no longer fail an upload. Attachments uploaded before this
  version have no thumbnail yet and are served at full size until `php artisan media-library:regenerate` is run.
- **New migration**, `add_cover_media_id_to_finisterre_tasks`: run `php artisan finisterre:update` (or publish the
  migrations and `php artisan migrate`) after upgrading. Applications compiling the package's views also need a fresh
  `npm run build`.
- Files on a **private attachments disk are now only served to users who can see their task**. The routes behind
  `/storage/finisterre-files` used to check one thing besides being logged in: that the user matched the assignee filter
  (`authenticatable_filter_column`/`_value`). So any user passing it could open any task's files, users restricted to
  their own tasks were refused the images in those tasks, and with the filter left empty nobody got anything. Each
  request now goes through the task policy (`viewAny` and `view`), and users limited by `userCanViewOnlyTheirTasks()`
  only see files from tasks they created. That covers attachments, their card thumbnails and rich editor images.
- A **rich editor image now belongs to the task it was pasted into**, and is served only to users who can see that task.
  Every upload is remembered in its uploader's session, and the first description or comment saved from that session
  with it adds it to the task's new `editor_files` column. Before, any description or comment loading an image was
  enough, so a user could write another task's image URL into a task of their own and be served it. Until it is saved
  anywhere, only its uploader is shown it, so it appears in the editor straight away. **New migration**,
  `add_editor_files_to_finisterre_tasks`. It gives the images already in descriptions and comments to every task loading
  them, so nothing that could be seen before the upgrade stops loading.
- The **private routes register themselves** whenever `attachments_disk` is not `public`, so switching the disk is the
  only step. The `(new FilamentRouteController)()` call earlier versions asked for in `bootstrap/app.php` can stay: it
  no longer registers the routes a second time. The routes point at controller methods now, so `route:cache` can cache
  them. The README has a new **Private attachments** section, and the config comment no longer names a controller class
  that does not exist.
- New **`finisterre:privatize-attachments`** command for hosts that switched to a private disk after using the public
  one. Task attachments uploaded before the switch stay on the public disk, and images pasted into descriptions and
  comments still load from `/storage/…`, where anybody with the link can open them. The command moves the attachments
  with their conversions, repointing their media rows without changing their ids so card images keep working. It moves
  the pasted images too and rewrites the HTML to load them through the checked route. It is a dry run unless `--force`
  is passed, `--keep-originals` copies instead of moving, and it writes straight to the tables, so no task change is
  logged and nobody is notified. An attachment with a file that cannot be copied stays on the public disk, and the files
  of it already copied are removed from the private disk rather than left behind untracked.
- **`finisterre:install` asks whether to store attachments on a private disk**, and **`finisterre:update` offers the
  switch** to applications still on the public disk. Either one adds a `finisterre` disk to `config/filesystems.php`,
  found with PHP's tokenizer so comments and strings in the file don't throw it off. It also sets `attachments_disk` in
  `config/finisterre.php`, publishing that file first if needed, and moves the files already uploaded. Once the disk is
  private, `finisterre:update` also offers to move anything still left on the public disk. `finisterre:update --check`
  counts a public disk, and files left behind on it, as outstanding.
- Fixed the **private attachments disk 404ing anything media library stores in a subdirectory**. The
  `storage/finisterre-files/{id}/{file}` route stopped at the first slash, so the conversions the card images are served
  from — `{id}/conversions/{name}-finisterre-card.jpg` — could never be reached on a host using the private `finisterre`
  disk.
- Tasks can be **renamed in the panel from the config file**: the new `label` and `plural_label` keys replace the word
  *Tasks* in the navigation entry, the board title, the breadcrumbs and the resource's own headings, so a host that
  calls them tickets or incidents no longer has to override the package's translations. Both default to `null`, which
  keeps the translated wording, and a value is run through the translator so it can be a translation key as well as a
  literal string.
- Fixed the **task resource's singular and plural labels rendering as `finisterre.task` / `finisterre.tasks`**: the two
  lines looked the translation up without the package's `finisterre::` namespace, so the raw key was shown wherever
  Filament used the resource's own label.
- Fixed **saving the settings page with SMS notifications or subtask notifications turned off** failing with *Undefined
  array key "sms_url"* (or `subtasks_notification_delay_minutes`). Fields hidden behind those toggles were left out of
  the submitted form, so the save handler had nothing to read; they are now submitted hidden too, and keep their stored
  values.

## 4.6.1 - 2026-09-08

- `finisterre:install` now **publishes the `tags` and `media` migrations** of spatie/laravel-tags and
  spatie/laravel-medialibrary when the application has neither the tables nor a published migration for them. Tasks
  carry tags and attachments, but both packages ship their migration as a stub `migrate` never sees until it is
  published, so a host that had never used them on its own ended the install with every Finisterre migration run and the
  board dying on its first query with *relation "tags" does not exist*. Tables that exist count whatever created them,
  and a published file counts as pending, so nothing is published twice.
- `finisterre:install` now **offers to create a Filament theme for every panel that has none**, through
  `php artisan make:filament-theme`, which also registers the theme in `vite.config.js` and on the panel provider. The
  package's views are compiled by the host's theme, so a panel without one showed the board unstyled no matter how many
  times `npm run build` ran — and the installer only printed a warning half-way through before declaring the install
  complete. A panel whose theme is declined is called out again at the end instead. The `@source` lines are now written
  relative to where each theme file sits, so a theme registered with `viteTheme()` outside `resources/css/filament/`
  gets the right path.
- `finisterre:update` reports the two spatie migrations in its table, offers to publish them when their tables are
  missing, lists a published one that has not run among the pending migrations, and counts a panel without a theme — or
  a theme missing its `@source` lines — as outstanding under `--check`.

## 4.6.0 - 2026-09-08

- **4.5.5 shipped 4.5.4's code and is skipped**: its tag was created on the commit the previous release already pointed
  at, so everything below was written for it but never left the repository. Upgrade straight to 4.6.0; there is nothing
  in 4.5.5 that is not here.
- The **Manage tag** workflow can no longer make that mistake. The commit to tag is now optional and defaults to the tip
  of the branch the run dialog is pointed at, so there is no SHA to copy from the wrong page; and before the tag is
  written the run refuses a commit that already carries a tag, one that is not on the chosen branch, and one whose
  `CHANGELOG.md` does not open with the version being tagged. It also publishes the GitHub release itself, taking the
  title from the tag and the notes from that changelog entry, instead of leaving a release to be drafted by hand with a
  title borrowed from the commit subject.
- The **creator avatar** on kanban cards is a little larger (24px instead of 20px), so the face tucked in behind the
  assignee is legible rather than a smudge.
- Fixed the **N+1 the board reported on hosts that keep user avatars in a media library**
  (`Model: App\Models\FilamentUser => Relation: App\Models\Media`). The cards resolved the people on them one lookup at
  a time, and reading the avatar of each then queried its media relation on its own. Everyone on the board is now
  fetched in a single query, with the media relation eager-loaded when the host's user model has one.
- The **breadcrumb on the create form leads back to the board** instead of to the tasks table, like the ones on the task
  and edit pages already did.
- The **filter panel on the board is folded away on a phone**, behind a *Filters* button that sits in the page header
  next to *Create task* and *Settings* and carries a badge with how many filters are on, so a filter left on is still
  visible while the panel is shut. Below the `lg` breakpoint the four fields stacked into four rows and pushed the
  columns off the screen; folding and unfolding happens in the browser, with no round trip. A folded panel leaves
  nothing behind either: the widget row it sits in is taken out of the page, so the board starts right under the header
  instead of after two stacked gaps. From `lg` up nothing changes: the panel is always open, the button is not rendered,
  and a tablet turned to landscape opens the panel again.

## 4.5.4 - 2026-09-03

- `finisterre:update` no longer offers to publish the **first migrations in an application the package grew out of**.
  Those applications built the tasks tables from migrations of their own, under names of their own, so the package's
  names for them appear neither in the migrations table nor in the schema dump — and the command read that as "never
  published" and offered to publish and run migrations against tables that have been there for years. It now uses the
  order the migrations must run in: a later migration can only have run against the schema the earlier ones leave
  behind, so everything before the last one known to have run counts as applied. The table it prints labels those *in
  schema*, next to the *squashed* ones a schema dump accounts for by name.

## 4.5.2 - 2026-09-03

- The package's Filament resources are now kept out of the panel's **global search** by default, so tasks no longer
  dilute the results of the host application's own resources. It is a stored setting like the rest: untick *Exclude
  tasks from global search* in the General section of the settings page, or set `exclude_from_global_search` to `false`
  in `config/finisterre.php`, to get the old behaviour back. Existing installations pick up the new setting row on the
  next `finisterre:update`.
- The **comment form now preselects the task's creator** in the "notify" field, so whoever opened the task hears back
  about it without the commenter having to remember to pick them. It is a default, not a rule: it can be removed like
  any other selection, and it is skipped when the creator is the one commenting. The field is reset back to it after
  each comment is posted.

## 4.5.1 - 2026-09-03

- `finisterre:update` now understands **squashed migrations**. In an application that ran `schema:dump --prune`, the
  Finisterre migrations it swallowed have no file left in `database/migrations` — only a row in the migrations table and
  the `INSERT` that recreates it in `database/schema`. The command used to read those as never published, offer to
  publish them, and then offer to run the fresh copies against tables that already exist. It now matches migrations by
  base name against both the migrations table and the schema dump, lists them as *squashed* in the table it prints, and
  leaves them alone. When it does publish a genuinely missing migration, it throws away the copies `vendor:publish`
  makes of the squashed ones in the same pass.
- `finisterre:update` also warns when a published migration already ran under a different file name — a copy published
  after the original was squashed away, which `migrate` would run a second time — and offers to delete it. `--check`
  counts it as outstanding.
- The scheduled date on the **edit comment** form now shows in 24-hour format like the create form: it was falling back
  to Filament's native browser picker, which renders 12-hour AM/PM. It now uses the same non-native picker, calendar
  icon and `d/m/y H:i` display format.

## 4.5.0 - 2026-09-02

- Board cards now show **who created the task**, not just who it is assigned to: the assignee's circle leads the stack
  and a smaller, dimmed one for the creator tucks in behind its right edge. It only appears when the two are different
  people, so a self-assigned task's card looks exactly as it did before, and a task nobody is assigned to now shows its
  creator instead of no avatar at all. Both circles carry a labelled tooltip ("Created by: …" / "Assigned to: …") where
  the assignee used to show a bare name. The creator's name comes from a second correlated subselect in the board query,
  next to the existing one for the assignee, so the board still loads the whole column in one query.
- The **create form now reads like the task page** it leads to: the title on top, then a row of three selectors where
  the page shows its badges (priority as inline coloured buttons in the same colours as its badge, assignee and tags
  with the same icons), and below them the description and attachments paired in one card, as on the task page. Priority
  is no longer a dropdown, so the four levels are one click away and the chosen one is coloured. Reporters, who may not
  assign, get that row in two columns so it still fills the width.
- The description editor is no longer a one-line box: it opens about eight lines tall on both the create and the edit
  form, so there is room to write without dragging it open first.
- The due date is gone from the create form: like the status, it is set from the task page, on the badge that shows it.
  New tasks are created without one.
- The status and priority enums now declare their colour to Filament, so the badges in the tasks table are coloured like
  the ones on the task page and the board instead of all grey.

## 4.4.2 - 2026-09-02

- Fixed an urgent task sending three SMS instead of one: the retry loop around the SMS request had no exit on success,
  so it ran all three attempts every time.
- The SMS now says who created the task ("[Urgent] task Fix the boiler. Created by: John Doe"). It uses its own
  `notification.sms` translation key, added in English, Spanish and Catalan, instead of borrowing the email subject
  line.
- Fixed the test suite on the oldest supported Laravel 12: the subtask digest tests released the job's unique lock with
  `Cache::getStore()->flushLocks()`, which only exists in recent 12.x patches. They now release it through `UniqueLock`,
  exactly as a queue worker does.
- Fixed the SMS test asserting on the creator's name: only the Filament suite boots the package service provider, so
  `__('finisterre::…')` came back as the raw key everywhere else and no notification text ever rendered. The base
  `TestCase` now registers the package translations.

## 4.4.1 - 2026-09-02

- A task set to done outside the board (the status quick action on the task page, or the host application) now jumps to
  the top of the done column instead of keeping the position it had in its previous column: the most recently finished
  task is the first one you see. Dragging a card into the done column still leaves it exactly where it was dropped.
- Fixed the attachments quick-action test replacing the modal's file state instead of adding to it, which read as
  removing the attachment the task already had and failed the suite (and with it `composer ci:check`, so every push).
- Fixed a 500 (`trim(): Argument #1 ($string) must be of type string, array given`) when going back to the board from a
  task with the browser's back gesture. The board page kept its filters in a public `filters` property, and Filament
  forwards a page property with exactly that name to every widget as a `pageFilters` mount param; the filter widget has
  no such property, so on the fresh page load the array ended up as an HTML attribute of the widget's lazy-loading
  placeholder. The property is now `taskFilters`, which also keeps it clear of the `filters` query-string key
  flowforge's board already uses for its own table filters. Bookmarked board URLs carrying the old `filters[...]`
  parameter still open, they just start with no filters applied.
- Going back to the board no longer unhides the archived tasks: the show-archived toggle arrives from the query string
  as the string `"false"`, which was read as truthy.

## 4.4.0 - 2026-09-02

- Clicking a task now opens a **task page** instead of the edit form: the board card, the list row, the redirect after
  creating or saving a task and every notification link land there. It shows the title as heading, a strip of badges for
  status, priority, assignee, due date, tags and attachment count, the description with its attachments, the subtasks
  panel, and the comments right below with the full width.
- Each badge on the task page is a quick action: status, priority and assignee change with one click from a dropdown,
  while tags, due date and attachments open a small modal (tags can still be created on the spot, and the attachments
  modal both uploads new files and removes existing ones). They persist exactly like the form did (observer,
  `updated_at`, notifications), and the page updates in place, so the board reflects the change on the next load. Users
  without `update` rights, or reporters looking at their own issues, see the same strip without the actions.
- Image attachments are shown as thumbnails on the task page and open in a lightbox built on Filament's own modal; other
  files keep their open and download links.
- The edit form is trimmed to title, description and attachments; everything else lives on the task page. Saving returns
  to the task page. Archive and unarchive moved to the task page header next to Edit and Delete.
- The package's notification links now target the `...resources.finisterre-tasks.view` route. The edit route still
  exists, so hosts that linked to it directly keep working.
- Added the `edit_task` translation the edit page breadcrumb already referenced, plus the new labels, in English,
  Spanish and Catalan.
- Development: a tracked `.githooks/pre-push` now runs the new `composer ci:check` (Pint in check mode, PHPStan, the
  test suite) before every push, so a push that CI would reject stops locally. `composer install` wires the clone up to
  it; `git push --no-verify` skips it.

## 4.3.0 - 2026-09-01

- Subtask changes now notify the task's assignee when somebody else makes them. Edits are grouped: the first change
  opens a five-minute window (configurable, and editable from the settings page) and everything done inside it arrives
  as one digest instead of one email per subtask. Additions, renames, ticks and deletions are all covered. The digest
  reports the net change over the window — a subtask added and deleted, a tick undone, or a rename reverted is never
  mentioned — because it diffs a snapshot carried in the queued job against the live checklist, so no extra table is
  involved. Grouping requires a queue worker and a shared, lock-capable cache store; see the README.
- Fixed `add_task_changes_table.php.stub` starting with a stray `The mi` before its opening PHP tag, which every host
  that published it emitted as inline output.
- `finisterre:uninstall` now also drops the `finisterre_subtasks` table, which it had never included.

## 4.2.1 - 2026-08-25

- Fixed the subtasks section showing up on the task create form: its `->hidden()` call was overwriting the preceding
  `->hiddenOn('create')`, so both conditions now live in a single callback.

## 4.2.0 - 2026-08-24

- New `php artisan finisterre:update` command for upgrades: it tables every migration the package ships against the file
  you published for it and whether it has run, then offers to publish the missing ones, run them, seed settings added by
  the new version, re-publish the Filament assets and rebuild the theme. It also reports added/dropped config keys and
  theme files missing their `@source` lines. `--check` reports without changing anything and exits non-zero when
  something is outstanding.
- The `finisterre:install` and `finisterre:uninstall` commands now use Laravel Prompts for every question and message.

## 4.1.1 - 2026-08-24

- Fixed a parse error in `tests/Feature/ConfigDeepMergeTest.php` that broke the test suite on PHP 8.3; parenthesisless
  `new` chaining is PHP 8.4 only.

## 4.1.0 - 2026-08-21

Subtasks moved from a `subtasks` json column on `finisterre_tasks` to their own `finisterre_subtasks` table, exposed as
a `FinisterreSubtask` model and a `subtasks()` HasMany relation on `FinisterreTask`. They remain one level deep — a
subtask has no children of its own.

- The custom `SubtasksField` form component and its Alpine view are gone, replaced by a dedicated
  `FinisterreSubtasksComponent` Livewire panel embedded in the task form. Every change — adding, ticking, renaming,
  deleting and drag-reordering — is written to the database immediately, so subtasks no longer depend on saving the
  task. The old field entangled the whole array and mutated it in place, which could silently drop edits, and it
  persisted a blank row for every "add" click that was never filled in; blank titles are now rejected outright.
- A completed subtask's title is struck through as soon as the box is ticked.
- The subtasks panel lives in its own collapsible "Subtasks" section, folded shut when the task has none and open when
  it does. Its header carries a done/total badge — hidden while there are no subtasks — that keeps counting along as
  boxes are ticked, without reopening the task.
- The subtasks panel is hidden while creating a task, since there is no task yet to attach them to; it appears once the
  task is saved.
- The kanban card shows a done/total counter beside the attachment and comment counters, and nothing at all when a task
  has no subtasks.
- New `finisterre.subtasks.table_name` config key.

Upgrading: run `php artisan vendor:publish --tag=finisterre-migrations` and `php artisan migrate`. The new migration
copies every existing json subtask into the new table (skipping blank ones) before dropping the column, and its `down()`
reverses both.

Note for anyone reading or writing subtasks outside the task form: `$task->subtasks` now returns a `Collection` of
`FinisterreSubtask` models instead of a plain array, and `subtasks` is no longer fillable or cast on `FinisterreTask`.

## 4.0.5 - 2026-07-10

Fix the "task created" notification email never arriving for tasks saved without a description. `toMail()` only renders
the description on creation (an update renders the changes list instead), and it passed the nullable `description`
straight into `embedImages()`, which was typed `string` — so the queued notification died with a `TypeError` and landed
in `failed_jobs`. `embedImages()` now accepts `?string` and returns an empty string for blank input, and `toMail()`
omits the description line entirely when there is no description.

## 4.0.4 - 2026-07-08

Extracted the comment actions out of `FinisterreCommentsComponent` into their own classes,
`Filament\Actions\EditCommentAction` and `Filament\Actions\PostponeCommentAction`.

Added a hidden `alt+y` shortcut on the comment composer that postpones the comment's notification to a random minute 4-5
hours out, clamped to working hours: past 21:00 it rolls to 07:00 the next morning, before 07:00 it starts from 07:00
the same day, and it never lands exactly on the hour.

## 4.0.3 - 2026-07-06

Config published by a host app is now merged recursively over the package defaults, so an app only has to declare the
keys it actually overrides — including nested ones such as `finisterre.comments.icons.delete` — instead of redeclaring
every sibling. `FinisterreServiceProvider::registerPackageConfigs()` overrides spatie/laravel-package-tools' shallow
merge for this. List arrays and scalars are still replaced wholesale, so a shorter published list no longer inherits the
package's trailing entries the way Laravel's own `replaceConfigRecursivelyFrom()` would.

## 4.0.2 - 2026-07-05

Replaced the `composer.json` placeholder description ("Helper package") with a real one, and corrected the author email.

## 4.0.1 - 2026-07-04

Added the package logo and displayed it in the README.

## 4.0.0 - 2026-07-01

**Breaking:** Renamed the package from `buzkall/finisterre` to `arzcode/finisterre` and the PHP namespace from
`Buzkall\Finisterre` to `Arzcode\Finisterre`. Consumers must update their `composer require` to `arzcode/finisterre` and
replace any `use Buzkall\Finisterre\…` imports (plugin, traits, contracts, policies, actions) with
`Arzcode\Finisterre\…`. Also update the Tailwind `@source` line to `vendor/arzcode/finisterre/resources/views`. All
other references (homepage, author, published asset paths under `public/css|js/arzcode/finisterre`) were updated to
match.

Documentation: replaced the placeholder tagline with a real package description, added a **Settings page** section
documenting the in-app configuration page (and the `userCanConfigureFinisterre()` gate), and trimmed duplicated
`filament:assets` / config-publish instructions from the README.

## 3.2.2 - 2026-07-01

Task notification emails now include the related record (the polymorphic `subject`) when a task was reported against
one, showing its resource type, label, and a deep link when available — the same information already displayed in the
task view. `FinisterreTask::subjectReportLink()` now resolves the Filament resource defensively so it renders safely
inside queued notifications where no panel is bootstrapped.

Fix two CI failures:

- **PHPStan**: `Call to an undefined method Illuminate\Database\Eloquent\Model::notify()` on
  `FinisterreTaskComment::deliver()`. The `creator()` relation targets the configurable `finisterre.authenticatable`
  model, which PHPStan resolves to the base `Eloquent\Model` (the `notify()` method comes from the app user's
  `Notifiable` trait). Added the same `@phpstan-ignore-line method.notFound` annotation already used in
  `FinisterreTaskObserver`.
- **run-tests**: dependency install failed on the Windows + Laravel 13 + `prefer-stable` job. The Windows runner
  stripped the `^` from the `pestphp/pest*` version constraints passed to `composer require`, turning `^4.0` into `4.0`
  (i.e. `4.0.*`) and pinning `pest-plugin-laravel` to `4.0.0`, which has no Laravel 13 support. Since these constraints
  are identical across the whole matrix and already declared in `composer.json` `require-dev`, removed them from the CI
  `composer require` line (and the matrix `include`) so `composer update` resolves them from `composer.json` instead.

## 3.2.1 - 2026-06-22

Fix the **"Asignada a" (assignee)** select showing no options when the assignable-users filter value was configured with
more than one value through the settings page. The settings page stores `authenticatable_filter_value` as a
comma-separated string (e.g. `super_admin,admin_l1`), but `AuthenticatableFilter::values()` wrapped the whole string in
a single-element array, producing `whereIn('role', ['super_admin,admin_l1'])` which matched zero rows. It now splits
comma-separated strings into individual, trimmed values. Added a helper text to the settings field documenting the
comma-separated format.

## 3.2.0 - 2026-06-17

When a scheduled (programmed) comment is delivered, its author now receives a confirmation email that the programmed
message has been sent, in addition to the recipients' comment notification.

Fix the `SettingsMigrationTest` failure on the `prefer-lowest` CI matrix. The test loaded the spatie/laravel-settings
stub via `base_path()`, which under Testbench resolves to the skeleton app (`vendor/orchestra/testbench-core/laravel`)
rather than the package root. Switched to a `__DIR__`-relative path, matching the other migration includes in the suite.

## 3.1.1 - 2026-06-16

Rename the `FinisterrePlugin::canConfigureFinisterre(bool|Closure)` config callback to
`userCanConfigureFinisterre(bool|Closure)` to match the `userCan*` naming of the other plugin callbacks.

Fix the CI test suite, which failed on every run with exit code 1 and no test output. The `<coverage><report>` block in
`phpunit.xml.dist` forced Pest 4 to collect code coverage on every run, which aborts when no coverage driver is
installed (CI sets up PHP with `coverage: none`). Removed the report outputs from the config; `<source>` is kept so
`--coverage` still works when a driver is available.

## 3.1.0 - 2026-06-13

Replace the settings **Active** toggle with an **Active environments** field (a comma-separated list like
`local,production`). Finisterre is now active whenever the current app environment matches one of the listed values; an
empty list means active everywhere, so an installed plugin is enabled by default. The value is stored in
`FinisterreSettings::$environments` and derived into `config('finisterre.active')` at runtime by `SettingsConfig`, so
every existing `config('finisterre.active')` gate keeps working unchanged. When the settings row is missing (not
migrated/seeded yet, i.e. not really installed) the plugin stays **inactive** unless an explicit
`FINISTERRE_ENVIRONMENTS` is set — an empty list only means "active everywhere" once the settings row exists, so a
half-installed plugin no longer activates and 500s the panel on its not-yet-registered routes. As an extra guard,
`TasksKanbanBoard::canAccess()` now also checks `Route::has()` for its own route, so if the board's slug collides with
an existing route in the host panel (its page route then isn't registered) the board is hidden instead of crashing the
whole panel — re-run the installer to pick a free slug. The settings page is no longer shown in the navigation menu —
it's opened from a **Settings** header action on the Kanban board instead. New
`FinisterrePlugin::userCanConfigureFinisterre(bool|Closure)` config callback gates both that header action and access to
the
settings page (`canConfigure()`), defaulting to `true`.

Make the installer self-healing for the settings rows. The settings migration only seeds the `finisterre.*` rows the
first time it runs; if they're later removed (e.g. by the uninstaller, which deletes the rows but leaves the migration
record in place) a plain `migrate` won't recreate them, so the install step that resolved `FinisterreSettings` silently
failed — the board-URL prompt never appeared and the database was left unseeded. The install now calls
`SettingsConfig::seedMissing()`, which idempotently recreates any missing rows directly via the settings migrator (from
a shared `SettingsConfig::defaults()` now also used by the migration, so the two can't drift). With the rows present,
the board-slug prompt fires again and picks a free path when the default (`tasks`) collides with an existing host route.

The `finisterre:uninstall` command now runs the final cleanup itself instead of printing instructions: it executes
`composer remove arzcode/finisterre` and then `npm run build` (stopping with a hint to run the command manually if
either fails). It also now deletes the published assets that `php artisan filament:assets` copied into the host's
`public/` folder (`public/css/arzcode/finisterre`, `public/js/relaticle/flowforge`, `public/css/relaticle/flowforge`),
and matches all eight published migration files by their known base names instead of a `*finisterre*` glob — the
previous glob missed `add_task_changes_table`, which has no "finisterre" in its file name.

Add a Cmd+S / Ctrl+S keyboard shortcut to the Finisterre settings page that saves the form.

Migrate the build to the Filament v5 / Tailwind v4 model: the package no longer compiles its own Tailwind stylesheet.
Following Filament v5's plugin guidance, `resources/css/app.css` now ships as **raw CSS** (only the non-utility `.fi-*`
overrides) and is registered directly via `FilamentAsset`; the utility classes used in the package's Blade views are
compiled by the host application's own theme, which already scans them through the `@source` lines the installer appends
to each `resources/css/filament/*/theme.css`. Removed the entire Tailwind 3 toolchain — `tailwindcss`,
`@tailwindcss/forms`, `@tailwindcss/typography`, `autoprefixer`, `postcss`, `postcss-import`,
`prettier-plugin-tailwindcss`, and `@awcodes/filament-plugin-purge` (the purge step only supported Filament 2.x/3.x and
is obsolete under Tailwind v4's on-demand engine) — along with `tailwind.config.js`, `postcss.config.js`, the compiled
`resources/dist/finisterre.css`, and the `build:styles`/`build:purge` scripts. The package no longer has a JS or CSS
build step — `resources/css/app.css` ships as-is. **A custom Filament theme is now required** for the kanban board and
task views to be styled — see the README "Filament Theme CSS" section. The only `dev` dependency is now `prettier`
(3.x).

Remove the unused `move-resources.sh` dev helper (and its `make-filament-resource` / `move-resources` Composer scripts).
Add `export-ignore` `.gitattributes` entries for dev-only root files (`package.json`, `package-lock.json`, `pint.json`,
`CHANGELOG.md`) so they're excluded from the distributed Composer package.

Add a Filament **settings page** (`ManageFinisterreSettings`) to configure the package from the panel instead of editing
`config/finisterre.php` and `.env`. Behavioral options — `active`, board `slug`, hidden statuses, fallback assignee,
assignable-users filter, comment avatars/icons, and the full SMS notification block — are now stored in the database via
`spatie/laravel-settings` (new `FinisterreSettings` class + a settings migration seeded from the current config
defaults). A `SettingsConfig` bridge overrides `config('finisterre.*')` at runtime so every existing read keeps working
unchanged, and falls back to the config-file defaults when the settings table hasn't been migrated yet. The page is
gated by `FinisterrePlugin::canViewAllTasks()` and is always registered (even when inactive) so the package can be
re-enabled from the UI. The plugin now **always registers** its routes (settings page, task resource and Kanban board)
and lets `active` gate access/navigation via each `canAccess()` (read at request time once config is hydrated) instead
of gating route registration — registering on a DB read was fragile and could make `filament.admin.pages.tasks`
undefined, 500-ing any panel that references that route. The installer now publishes/runs the settings migration
(skipping it when the host already has a `settings` table), prompts for the task-board URL path (probing the registered
routes for a free path so it suggests the canonical `admin/tasks`, falling back to `admin/finisterre` and then
`admin/finisterre-2`, `admin/finisterre-3`, … when the host already serves the earlier ones — rather than the stored
slug, which `SettingsConfig` would resurface from a prior install; the probe ignores Finisterre's own routes so a
re-install doesn't treat the board it registered last time as a collision; it parses the board segment from the answer
and re-prompts, with a "use it anyway?" escape hatch, when the chosen path is still taken by another route in the panel)
and stores it in settings, and activates the package via settings rather than writing `FINISTERRE_ACTIVE` to `.env`; the
uninstaller removes the stored `finisterre` settings. The panel-provider patcher detects an existing `->plugins(` array
regardless of formatting (e.g. the array opening on the next line) and injects into it; when the provider has no plugins
array at all it appends a `->plugins([FinisterrePlugin::make()])` call at the bottom of the `$panel` chain. Structural
values (table names, model class, policies, guard, panel slug, locales) remain config-only.

The installer now also adds a Tailwind `@source` line for the flowforge Kanban views (
`vendor/relaticle/flowforge/resources/views`) to each host `theme.css`, alongside the existing finisterre one, so the
task board renders styled (and the uninstaller removes both). `FinisterreTask` gains a lazy-load-safe `attachments`
accessor: under `Model::shouldBeStrict()`, Filament's `SpatieMediaLibraryFileUpload` internally reads
`data_get($record, 'attachments')`, which previously threw a `MissingAttributeException`; the accessor returns the
already-loaded media for the field's collection (or an empty collection) without triggering a query.

On the settings page, the three comment-icon fields are now searchable Heroicon pickers instead of free-text inputs. A
new `HasIconOptions` trait builds a static, `allowHtml` option list of the outline Heroicons (keyed by their
`heroicon-o-…` identifier, labelled with an inline SVG read straight from the blade-heroicons package and a readable
name), so the options preload on open and a `getOptionLabelUsing` fallback still renders any stored value — including
legacy `heroicon-s-…` ones. The default comment icons changed from solid to outline to match. The
`fallback_notifiable_id` select is `preload()`ed.

Add a `finisterre:uninstall` command that reverses the installer: removes `FinisterrePlugin::make()` and its import from
every `*PanelProvider.php`, strips `FinisterreUserTrait` from `app/Models/User.php`, removes the Tailwind `@source` line
from each `resources/css/filament/*/theme.css`, deletes `FINISTERRE_ACTIVE` from `.env`, and (each behind a
confirmation) drops the Finisterre tables, deletes the published migration files, and deletes the published config.
Every step is idempotent and skips with a message when the host project doesn't match the expected shape.

Restrict GitHub Actions workflow permissions: add a top-level `permissions: contents: read` block to `phpstan.yml` and
`run-tests.yml` so they no longer inherit the default write-all token (flagged by Laravel Moat). The
`dependabot-auto-merge.yml` and `fix-php-code-style-issues.yml` workflows keep their minimal write scopes since they
merge PRs / commit style fixes.

SHA-pin all GitHub Actions: replace every `uses:` tag/branch ref with the full-length commit SHA (tag kept as a trailing
comment) across all four workflows, preventing mutable-tag supply-chain attacks (also flagged by Laravel Moat).

Add a `SECURITY.md` disclosure policy directing vulnerability reports to GitHub Private Vulnerability Reporting or
email, so researchers have a private channel instead of public issues (flagged by Laravel Moat).

Add Laravel 13 support: widen `orchestra/testbench` to `^10.9|^11.1` and update the test matrix to run against Laravel
13 (Testbench 11) and 12 (Testbench 10), dropping the Laravel 10 and 11 rows. The full test suite passes on Laravel 13.

Fix all 31 PHPStan errors (CI had been red since May). Add missing `@property` annotations and `comments()` relation
generics to `FinisterreTask`, document the Filament `$form` magic property on the three form components, use `getKey()`
instead of the magic `$id` and `$this->record` instead of `getRecord()` in the observer/edit page, and scope
`ignoreErrors` for three genuine false-positives (package `env()` in config, public-API traits, and the unresolvable
`finisterre::` view namespace).

## 3.0.0 - 2026-05-26

Add a `finisterre:install` command (powered by spatie/laravel-package-tools) that drives the full setup in one shot:
publishes the config and migrations, prompts to run migrations, appends `FINISTERRE_ACTIVE=true` to `.env`, runs
`php artisan filament:assets`, injects `FinisterrePlugin::make()` into every
`app/Providers/Filament/*PanelProvider.php`, adds `use FinisterreUserTrait;` to `app/Models/User.php`, and appends the
Tailwind `@source` line to every `resources/css/filament/*/theme.css`. Each auto-patch step is idempotent and falls back
to a printed instruction when the host project doesn't match the expected shape.

**Breaking:** `FinisterrePlugin::$canViewAllTasks` now defaults to `true`. Existing apps that were relying on the
previous "no one can see tasks unless a closure is wired" default must call `->userCanViewAllTasks(fn() => false)`
explicitly to keep the resource hidden. Without this change `FinisterrePlugin::make()` alone left the resource hidden in
every panel, which is rarely what integrators want.

**Breaking:** Views, assets, translations, migrations and commands are now registered regardless of `FINISTERRE_ACTIVE`.
Only the scheduled-comments scheduler still gates on the flag. This unblocks `php artisan vendor:publish` (and
`finisterre:install`) before the flag has been set, and makes the package's blade views renderable in tooling and tests
without toggling the config.

## 2.3.1 - 2026-05-26

Turn the notify field's "select all" suffix action into a toggle: once every recipient is selected it switches to a "
deselect all" action that clears the field on a second click. Swap the heroicon to `users` / `user-minus` so the
affordance fits the field context.

## 2.3.0 - 2026-05-26

Add a "select all" suffix action to the notify field on the comment form. When the available recipients list has more
than one entry, the action populates the field with every user in a single click.

Fix the kanban board styles by adding the flowforge package's blade views to the Tailwind content paths. Previously the
arbitrary utilities used by flowforge (column widths, empty-column min-height, etc.) weren't compiled into
`finisterre.css`, leaving the board's columns visually broken.

## 2.2.2 - 2026-05-21

Fix the authenticatable filter when `authenticatable_filter_value` is a backed enum (or an array of them). The previous
`(array)` cast left enum instances in the `whereIn` and `in_array` checks, so assignable-user filtering and file-access
authorization silently failed to match. Values are now normalized through the new `AuthenticatableFilter` helper, which
unwraps backed enums to their scalar value.

## 2.2.0 - 2026-05-21

Add issue reporting from your own models. Models implementing the new `FinisterreReportable` contract (with the optional
`InteractsWithFinisterreReports` trait for defaults) can be reported against via the new `ReportIssueAction`, which
opens a modal for a title, description and attachments (images, PDF and videos up to 3 MB) and links the created task
back to the originating record through a polymorphic `subject`. The task form shows the related record, prefixed with
its translated resource label, linking back to it. Run `php artisan vendor:publish --tag="finisterre-migrations"`
followed by `php artisan migrate` to pick up the new `add_subject_to_finisterre_tasks` migration.

## 2.1.4 - 2026-05-20

Fix comment email notifications showing the wrong comment. The notification now carries the specific comment that
triggered it instead of guessing the task's latest comment, which sent stale (often the previous) content once comment
delivery was queued and scheduled comments were involved.

Convert the kanban `order_column` to an integer. Existing installs whose column is still a decimal should run
`php artisan vendor:publish --tag="finisterre-migrations"` followed by `php artisan migrate` to pick up the new
`convert_order_column_to_integer_in_finisterre_tasks` migration, which renumbers each status column to clean
`10, 20, 30, …` values before changing the column type.

## 2.1.3 - 2026-05-19

Set the comment scheduling date picker to non-native so the calendar renders consistently across browsers.

## 2.1.2 - 2026-05-18

Show the `scheduled_for` date in comment emails.

## 2.1.1 - 2026-05-14

Fix the comments count to exclude pending scheduled comments.

## 2.1.0 - 2026-05-14

Ship the scheduled comments functionality and related styling fixes.

## 2.0.20 - 2026-05-14

Add scheduled comments: comments can be queued for a future delivery time and are dispatched by the new
`finisterre:dispatch-scheduled-comments` scheduled command. Run
`php artisan vendor:publish --tag="finisterre-migrations"` followed by `php artisan migrate` to pick up the new
`add_scheduling_to_finisterre_task_comments` migration.

Add `finisterre:reset-sequences` command. Resets every PostgreSQL sequence in the `public` schema to `MAX(id)`, fixing
the `duplicate key value violates unique constraint "migrations_pkey"` (and similar) errors that appear after importing
a database dump that doesn't include sequence values. No-op on non-PostgreSQL connections.

## 2.0.19 - 2026-05-13

Stop overriding `tags.tag_model` config globally; the package now pins its tag class internally via
`FinisterreTask::getTagClassName()`. This lets host apps keep using `spatie/laravel-tags` for their own models without
interference.

Show all tags on the kanban board cards instead of only the first one.

Fix PostgreSQL error when editing a task with tags. The Filament tags `Select` no longer relies on `->relationship()`
(which triggers `select distinct tags.*` over json columns on PG); options load and tag sync are handled explicitly.

## 2.0.18 - 2026-05-12

Refactor resource structure and use a Select for Spatie Tags

## 2.0.17 - 2026-04-27

Use authenticatable_attribute for the comment author display name

## 2.0.16 - 2026-04-22

Preload assignee users

## 2.0.15 - 2026-04-22

Fix query for postgresql

## 2.0.14 - 2026-04-22

Add user name attribute config

## 2.0.13 - 2026-04-20

Filter assignee by several roles

## 2.0.12 - 2026-04-20

Filter assignee by role

## 2.0.11 - 2026-04-20

Force filters to show in one row

## 2.0.10 - 2026-04-20

Force filters to show in one row

## 2.0.9 - 2026-04-20

Force filters to show in one row

## 2.0.8 - 2026-04-20

Stop hardcoding the name column in user query

## 2.0.7 - 2026-03-16

Stop notifying tasks moved to Done

## 2.0.6 - 2026-03-02

fix rich editor in comments

## 2.0.5 - 2026-02-26

Improvements for different roles

## 2.0.4 - 2026-02-26

Fix error ordering tabs in kanban

## 2.0.3 - 2026-02-18

Fix problem with images in RichEditor

## 2.0.2 - 2026-02-17

Fix filament actions import

## 2.0.1 - 2026-02-10

Fix catalan translation. Add has_changes indicator

## 2.0.0 - 2026-02-09

Upgrade to filament 5 and new kanban board

## 1.21.0 - 2026-02-09

Rename Task list

## 1.20.5 - 2026-01-26

Third time is a charm

## 1.20.4 - 2026-01-26

Fix tags relationship

## 1.20.3 - 2026-01-26

Fix tags relationship

## 1.20.2 - 2026-01-26

Fix tags table name

## 1.20.1 - 2026-01-26

Make tags translatable

## 1.20.0 - 2026-01-26

Add catalan translation

## 1.19.1 - 2025-12-18

Rollback route for notifications

## 1.19.0 - 2025-12-10

Improve new projects installation

## 1.18.5 - 2025-10-08

Improve comment styles

## 1.18.4 - 2025-10-08

Add taskChange on create and fix comment width

## 1.12.0 - 2025-06-25

Add action to archive tasks

## 1.11.1 - 2025-06-24

Convert edit modal to page

## 1.10.1 - 2025-05-13

Fix translations in enum trait

## 1.10.0 - 2025-05-13

Add subtasks

## 1.9.18 - 2025-05-07

Filter notifiable users by active flag (if exists)

## 1.9.17 - 2025-05-06

Parse urls in comments

## 1.9.16 - 2025-05-05

Add phpDocs

## 1.9.15 - 2025-05-05

Add phpDocs

## 1.9.14 - 2025-05-05

Add phpDocs

## 1.9.13 - 2025-05-05

Add phpDocs

## 1.9.12 - 2025-05-05

Extra checks for comments

## 1.9.11 - 2025-05-05

Check comment is defined

## 1.9.10 - 2025-05-05

Add type to record model

## 1.9.9 - 2025-05-05

Add type to record model

## 1.9.8 - 2025-05-05

Yet another phpstan fix

## 1.9.7 - 2025-05-05

Fix controller extension

## 1.9.6 - 2025-05-05

Ignore line for phpstan

## 1.9.5 - 2025-05-05

Ignore line for phpstan

## 1.9.4 - 2025-05-05

Fix check access policy

## 1.9.3 - 2025-04-03

Fix comments notifications

## 1.9.2 - 2025-03-25

Add filter by assignee

## 1.9.1 - 2025-03-24

Fix notification sent

## 1.9.0 - 2025-03-24

Send Filament notifications
Improve task filters

## 1.8.4 - 2025-03-14

Change the way wasRecentlyCreated is checked

## 1.8.3 - 2025-03-13

Change the way wasRecentlyCreated is checked

## 1.8.2 - 2025-03-13

Add implements ShouldQueue to the notifications

## 1.8.1 - 2025-03-13

Set timeout for sms and retries

## 1.8.0 - 2025-03-12

Laravel 12 support and align with kanban new version

## 1.7.3 - 2025-02-17

Fix guard call

## 1.7.2 - 2025-02-17

Fix previous

## 1.7.1 - 2025-02-17

Add guard for route

## 1.7.0 - 2025-02-17

Add SMS Notification
Change Attachment handling

## 1.6.8 - 2025-01-28

Fix problem with dark mode

## 1.6.7 - 2025-01-09

Add instructions to override the policy

## 1.6.6 - 2025-01-08

Missing translations

## 1.6.5 - 2025-01-08

Missing translations

## 1.6.4 - 2025-01-08

Add new status

## 1.6.3 - 2024-12-09

Fix error losing focus on comments

## 1.6.2 - 2024-12-04

Fix css height for images in the comments mailDiFix css height for images in the comments mail

## 1.6.1 - 2024-12-04

Allow edit description

## 1.6.0 - 2024-12-04

Improve notifications and edit taks

## 1.5.1 - 2024-11-25

Minor fixes

## 1.5.0 - 2024-11-21

Improve task notifications

## 1.4.0 - 2024-11-21

Add icons to tasks
Allow to notify comments

## 1.3.0 - 2024-11-19

Private attachments
Improve mail notifications

## 1.2.1 - 2024-11-18

Fix mail sending

## 1.2.0 - 2024-11-18

First approach to notifications

## 1.1.0 - 2024-11-18

**Full Changelog**: https://github.com/arzcode/finisterre/compare/1.0.0...1.1.0

## 1.0.0 - 2024-11-18

Out of beta
Tags, search and more config

## 0.5.3 - 2024-10-11

npm build

## 0.5.2 - 2024-10-11

Fix permission

## 0.5.1 - 2024-10-11

Missing label

## 0.5.0 - 2024-10-11

Add task comments inside the modal

## 0.4.1 - 2024-09-17

Fix error loading package

## 0.3.0 - 2024-09-12

Add Kanban page

## 0.1.0 - 2024-06-28

### What's Changed

First version of the package

## 0.2.0 - 2024-08-26

### What's Changed

Filament resource and translations
