<?php

use Arzcode\Finisterre\Models\FinisterreTask;
use Arzcode\Finisterre\Support\TextSearch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function() {
    foreach (['☕️Café RSB', 'Boiler check', 'Invoices'] as $title) {
        DB::table('finisterre_tasks')->insert([
            'title'       => $title,
            'description' => $title === 'Invoices' ? '<p>Send them to the <strong>gestoría</strong></p>' : null,
            'status'      => 'open',
            'priority'    => 'low',
        ]);
    }
});

function searchTitles(string $search): array
{
    return TextSearch::apply(FinisterreTask::withoutGlobalScopes(), $search, ['title', 'description'])
        ->orderBy('id')
        ->pluck('title')
        ->all();
}

it('ignores the case', function() {
    expect(searchTitles('caf'))->toBe(['☕️Café RSB'])
        ->and(searchTitles('BOILER'))->toBe(['Boiler check']);
});

it('needs every word, in any order and in any of the columns', function() {
    expect(searchTitles('rsb   café'))->toBe(['☕️Café RSB'])
        ->and(searchTitles('invoices gestoría'))->toBe(['Invoices'])
        ->and(searchTitles('café boiler'))->toBe([]);
});

it('finds everything for an empty search', function() {
    expect(searchTitles('   '))->toHaveCount(3);
});

it('does not use unaccent outside PostgreSQL', function() {
    $sql = TextSearch::apply(FinisterreTask::withoutGlobalScopes(), 'cafe', ['title'])->toSql();

    expect($sql)->not->toContain('unaccent');
});

it('forgets the cached answer about unaccent, so creating the extension takes effect', function() {
    Cache::put('finisterre.text-search.unaccent.testing', false);

    TextSearch::forget();

    expect(Cache::has('finisterre.text-search.unaccent.testing'))->toBeFalse();
});
