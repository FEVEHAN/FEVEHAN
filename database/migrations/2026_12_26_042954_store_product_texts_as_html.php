<?php

use App\Domain\Content\EditorText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A product's summary and description are written in a rich editor now: the
 * plain texts already stored become the same words in paragraphs (a blank
 * line started one). A text that is HTML already is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rewrite(fn (string $text): string => EditorText::html($text));
    }

    /** Back to plain text with a blank line between paragraphs; emphasis and links written since are lost. */
    public function down(): void
    {
        $this->rewrite(fn (string $text): string => implode("\n\n", EditorText::lines($text)));
    }

    /** @param  Closure(string): string  $write */
    private function rewrite(Closure $write): void
    {
        DB::table('products')->select(['id', 'summary', 'description'])->eachById(function (object $product) use ($write): void {
            $changes = [];

            foreach (['summary', 'description'] as $column) {
                $texts = json_decode((string) $product->{$column}, true);

                if (! is_array($texts)) {
                    continue;
                }

                $written = array_map(fn (mixed $text): mixed => is_string($text) ? $write($text) : $text, $texts);

                if ($written !== $texts) {
                    $changes[$column] = json_encode($written, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            if ($changes !== []) {
                DB::table('products')->where('id', $product->id)->update($changes);
            }
        });
    }
};
