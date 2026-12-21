<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\ServicePages\Pages\EditServicePage;
use App\Filament\Resources\ServicePages\Schemas\ServicePageForm;
use App\Filament\Resources\ServicePages\ServicePageResource;
use App\Models\Page;
use Filament\Schemas\Schema;

/** A service page listed among the pages (Page::GENERAL), in the service pages' form. */
class EditSitePage extends EditServicePage
{
    protected static string $resource = PageResource::class;

    public function mount(int|string $record): void
    {
        ServicePageResource::ensure();

        parent::mount($record);

        /** @var Page $page */
        $page = $this->getRecord();

        abort_unless(in_array($page->key, Page::GENERAL, true), 404);
    }

    public function form(Schema $schema): Schema
    {
        return ServicePageForm::configure($schema);
    }
}
