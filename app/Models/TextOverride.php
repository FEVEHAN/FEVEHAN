<?php

namespace App\Models;

use App\Domain\Content\TextOverrides;
use Database\Factories\TextOverrideFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A sentence of a storefront page as the panel wrote it, instead of the
 * one in the template (Ayarlar › Sayfa Metinleri). The template's Turkish
 * text is the key: source is that text, locale the language the new text
 * is for, value the new text. Saving or deleting one clears the cache the
 * translator reads, so the page changes at once.
 */
#[Fillable(['locale', 'source_hash', 'source', 'value'])]
class TextOverride extends Model
{
    /** @use HasFactory<TextOverrideFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(fn () => TextOverrides::forget());
        static::deleted(fn () => TextOverrides::forget());
    }
}
