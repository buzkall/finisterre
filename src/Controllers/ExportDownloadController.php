<?php

namespace Arzcode\Finisterre\Controllers;

use Arzcode\Finisterre\Support\TasksMarkdownExport;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Hands over a markdown export (see TasksMarkdownExport) through the short-lived
 * signed link the board's export action redirects to, and deletes it once sent.
 *
 * A download rather than a Livewire response, which would carry the whole ZIP
 * base64-encoded inside its JSON.
 */
class ExportDownloadController extends Controller
{
    public const PATH = 'finisterre/exports';

    /** How long the link downloads its export, in minutes. */
    public const MINUTES = 10;

    public static function register(): void
    {
        if (app()->routesAreCached()) {
            return;
        }

        Route::get(self::PATH . '/{file}', static::class)
            ->where('file', '[A-Za-z0-9-]+\.zip')
            ->middleware(ValidateSignature::class)
            ->name('finisterre.export-download');
    }

    public static function url(string $file): string
    {
        return URL::temporarySignedRoute('finisterre.export-download', now()->addMinutes(self::MINUTES), ['file' => $file]);
    }

    public function __invoke(string $file): BinaryFileResponse
    {
        $path = TasksMarkdownExport::directory() . '/' . basename($file);

        abort_unless(is_file($path), 404);

        return response()->download($path, preg_replace('/-[a-z0-9]{8}\.zip$/', '.zip', $file))->deleteFileAfterSend();
    }
}
