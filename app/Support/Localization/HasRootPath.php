<?php

namespace App\Support\Localization;

/**
 * A model that lives in the root namespace of the URL plan (products,
 * categories, scents): its address is /<slug>/ in Turkish and
 * /en/<slug>/ in English, with no type prefix (decision 0058).
 */
interface HasRootPath
{
    /** The path without slashes or language prefix: "amber-ve-sedir", "mum/kokulu-mum". */
    public function rootPath(string $locale): string;
}
