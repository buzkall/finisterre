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

    /** @var array<string, true> the paths in the ZIP already taken */
    protected array $taken = [];

    /** @var list<string> copies of the files, which ZipArchive reads only when it is closed */
    protected array $copies = [];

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

        // The random part keeps the name from being guessed; downloadName() drops it.
        $name = 'tasks-' . now()->format('Y-m-d-His') . '-' . Str::lower(Str::random(8)) . '.zip';

        $this->zip = new ZipArchive;

        if ($this->zip->open(self::directory() . '/' . $name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export at ' . self::directory() . '/' . $name);
        }

        try {
            $this->zip->addFromString('tasks.md', $this->markdown());
            $this->zip->close();
        } finally {
            File::delete($this->copies);
        }

        return $name;
    }

    /** The name the ZIP is downloaded as: build()'s name without its random part. */
    public static function downloadName(string $file): string
    {
        return (string)preg_replace('/-[a-z0-9]{8}\.zip$/', '.zip', $file);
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
            fn(string $disk, string $path): string => $this->asset($task, $disk, $path)
        ))->toMarkdown()));

        return $intro . "\n\n" . $tasks->implode("\n\n---\n\n") . "\n";
    }

    /**
     * Puts the file in the ZIP, once however many times it is linked, and returns
     * its path there. A file that cannot be read keeps its name only.
     *
     * Streamed into a temporary copy rather than read into a string: ZipArchive
     * holds every string it is given until it is closed, so a project with large
     * attachments would need them all in memory at once.
     */
    protected function asset(FinisterreTask $task, string $disk, string $path): string
    {
        $key = $disk . ':' . $path;

        if (isset($this->added[$key])) {
            return $this->added[$key];
        }

        $copy = $this->copy($disk, $path);

        if ($copy === null) {
            return basename($path);
        }

        $target = $this->uniquePath('assets/' . $task->id . '/' . $this->safeName(basename($path)));
        $this->zip->addFile($copy, $target);
        $this->taken[$target] = true;

        return $this->added[$key] = $target;
    }

    protected function copy(string $disk, string $path): ?string
    {
        $stream = rescue(fn() => Storage::disk($disk)->readStream($path), null, report: false);

        if (! is_resource($stream)) {
            return null;
        }

        $this->copies[] = $copy = Typed::string(tempnam(sys_get_temp_dir(), 'finisterre-export-'));

        // Given the stream, file_put_contents() copies it in chunks.
        file_put_contents($copy, $stream);
        fclose($stream);

        return $copy;
    }

    protected function uniquePath(string $path): string
    {
        $candidate = $path;
        $suffix = 2;

        while (isset($this->taken[$candidate])) {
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
