<?php

namespace Arzcode\Finisterre\Support;

use Arzcode\Finisterre\Models\FinisterreTask;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Several tasks as one ZIP, to size up the pending work or hand a whole project to
 * an assistant: a tasks.md with each task as "Copy as markdown" writes it, and an
 * assets folder with their attachments and the images of their descriptions and
 * comments, which the markdown links by relative path. Unlike the copy's signed
 * links, these keep working however long after the export the file is opened.
 *
 * The ZIP is built under storage/app and served once by a signed link (see
 * ExportDownloadController), which deletes it after sending it. Exports nobody
 * downloaded are cleared when the next one is built.
 */
class TasksMarkdownExport
{
    public const DIRECTORY = 'finisterre-exports';

    /** How long an export not downloaded is kept, in hours */
    protected const KEEP_HOURS = 24;

    protected ZipArchive $zip;

    /** @var array<string, string> path in the ZIP of each file already added, keyed by disk and path */
    protected array $added = [];

    /**
     * @param  Collection<int, FinisterreTask>  $tasks
     */
    public function __construct(protected Collection $tasks) {}

    /**
     * Builds the ZIP and returns its file name, inside directory().
     */
    public function build(): string
    {
        $this->prune();

        File::ensureDirectoryExists(self::directory());

        $name = 'tasks-' . now()->format('Y-m-d-His') . '-' . Str::lower(Str::random(8)) . '.zip';

        $this->zip = new ZipArchive;

        if ($this->zip->open(self::directory() . '/' . $name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export at ' . self::directory() . '/' . $name);
        }

        $this->zip->addFromString('tasks.md', $this->markdown());
        $this->zip->close();

        return $name;
    }

    public static function directory(): string
    {
        return storage_path('app/' . self::DIRECTORY);
    }

    protected function markdown(): string
    {
        $intro = '> ' . __('finisterre::finisterre.export_markdown.intro', [
            'count' => $this->tasks->count(),
            'date'  => now()->format('d/m/Y H:i:s'),
        ]);

        $tasks = $this->tasks->map(fn(FinisterreTask $task): string => trim((new TaskMarkdown(
            $task,
            fn(string $disk, string $path, string $name): string => $this->asset($task, $disk, $path, $name)
        ))->toMarkdown()));

        return $intro . "\n\n" . $tasks->implode("\n\n---\n\n") . "\n";
    }

    /**
     * Copies the file into the ZIP, once however many times it is linked, and
     * returns its path there. A file that cannot be read keeps the name only.
     */
    protected function asset(FinisterreTask $task, string $disk, string $path, string $name): string
    {
        $key = $disk . ':' . $path;

        if (isset($this->added[$key])) {
            return $this->added[$key];
        }

        $contents = rescue(fn(): ?string => Storage::disk($disk)->get($path), null, report: false);

        if (! is_string($contents)) {
            return $name;
        }

        $target = $this->uniquePath('assets/' . $task->id . '/' . $this->safeName($name));
        $this->zip->addFromString($target, $contents);

        return $this->added[$key] = $target;
    }

    protected function uniquePath(string $path): string
    {
        $taken = array_flip($this->added);
        $candidate = $path;
        $suffix = 2;

        while (isset($taken[$candidate])) {
            $candidate = preg_replace('/(\.[^.\/]*)?$/', '-' . $suffix++ . '$1', $path, 1) ?? $path;
        }

        return $candidate;
    }

    /** Spaces and brackets would break the markdown link that points here. */
    protected function safeName(string $name): string
    {
        $name = (string)preg_replace('/[^\pL\pN._-]+/u', '-', basename($name));

        return trim($name, '-') ?: 'file';
    }

    protected function prune(): void
    {
        if (! File::isDirectory(self::directory())) {
            return;
        }

        $cutoff = now()->subHours(self::KEEP_HOURS)->getTimestamp();

        foreach (File::files(self::directory()) as $file) {
            if ($file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
            }
        }
    }
}
