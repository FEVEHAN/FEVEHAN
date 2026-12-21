<?php

namespace App\Filament\Resources\Newsletters\Support;

use App\Mail\Newsletter\NewsletterIssue;
use App\Models\Newsletter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** The newsletter as it arrives, on a computer and on a phone, side by side; the reader is the signed-in person. */
final class NewsletterPreview
{
    public static function frames(Newsletter $newsletter): HtmlString
    {
        $user = Auth::user();
        $html = e((new NewsletterIssue($newsletter, (string) $user?->email, $user?->first_name))->render());

        $frame = fn (string $title, string $size): string => '<figure style="margin:0;min-width:0;'.$size.'">'
            .'<figcaption style="margin-bottom:8px;font-size:.875rem;">'.e($title).'</figcaption>'
            .'<iframe title="'.e($title).'" sandbox="" style="display:block;width:100%;height:720px;border:1px solid #E1DED9;border-radius:8px;background:#F5F4F2" srcdoc="'.$html.'"></iframe></figure>';

        return new HtmlString('<div style="display:flex;flex-wrap:wrap;gap:24px;">'
            .$frame(__('Bilgisayar'), 'flex:1 1 500px;')
            .$frame(__('Telefon'), 'flex:0 1 340px;').'</div>');
    }
}
