<?php

namespace Arzcode\Finisterre\Filament\Resources\FinisterreTask\Pages;

use Arzcode\Finisterre\Filament\Resources\FinisterreTaskResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFinisterreTasks extends ListRecords
{
    protected static string $resource = FinisterreTaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * Offered in Spotlight (pxlrbt/filament-spotlight) only to those who get the
     * table in the sidebar. Those who see all tasks have the board instead, and
     * Spotlight offers them that.
     */
    public static function shouldRegisterSpotlight(): bool
    {
        return FinisterreTaskResource::shouldRegisterNavigation();
    }

    /**
     * Spotlight names a resource page "{resource} / {navigation label}", and
     * Filament leaves a list page's navigation label as its class name ("List
     * Finisterre Tasks"), so this uses the list breadcrumb ("Listado").
     */
    public static function getNavigationLabel(): string
    {
        return __('filament-panels::resources/pages/list-records.breadcrumb');
    }
}
