<?php

use Arzcode\Finisterre\Support\TextSearch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** A failed statement aborts the transaction it runs in, and this one may fail on purpose. */
    public $withinTransaction = false;

    /**
     * On PostgreSQL the task search ignores accents through the unaccent extension.
     * Creating it needs a role allowed to (the database owner can, since unaccent is
     * a trusted extension from PostgreSQL 13), so a role that can't is told why,
     * and the search keeps ignoring only the case.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        try {
            DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        } catch (Throwable $exception) {
            logger()->warning('Finisterre could not create the unaccent extension, so the task search will not ignore accents. Run `CREATE EXTENSION unaccent` as a superuser to turn it on.', [
                'exception' => $exception->getMessage(),
            ]);
        }

        TextSearch::forget();
    }

    // Other code in the database may use the extension, so it is left in place.
    public function down(): void {}
};
