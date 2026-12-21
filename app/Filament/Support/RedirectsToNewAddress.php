<?php

namespace App\Filament\Support;

use Filament\Resources\Pages\EditRecord;

/**
 * An edit page whose record is addressed by its slug: when a save changes
 * the slug, the page moves to the new address, so a reload does not look
 * for the old one.
 *
 * @mixin EditRecord
 */
trait RedirectsToNewAddress
{
    protected function getRedirectUrl(): ?string
    {
        $resource = static::getResource();
        $record = $this->getRecord();

        if (! method_exists($resource, 'getRecordAddressAttribute') || ! $record->wasChanged($resource::getRecordAddressAttribute())) {
            return null;
        }

        return $resource::getUrl('edit', ['record' => $record]);
    }
}
