<?php

namespace App\Http\Controllers\Admin;

use App\Support\Localization\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The user menu's language switch: saves the staff member's panel language
 * (users.locale) and returns to the page they were on.
 */
class AdminLocaleController
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->is_admin && in_array($locale, Locales::all(), true), 403);

        $user->forceFill(['locale' => $locale])->save();

        $previous = url()->previous();

        return redirect()->to(str_contains($previous, '/admin') ? $previous : '/admin');
    }
}
