<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /.well-known/security.txt (RFC 9116): where a researcher reports a
 * security hole. The contact is the shop's e-mail (config shop.company.email)
 * or shop.security_contact; Expires is a year ahead, so the file never
 * names a date that passed.
 */
class SecurityTxtController
{
    use SendsGeneratedFile;

    public function __invoke(Request $request): Response
    {
        $contact = (string) (config('shop.security_contact') ?: config('shop.company.email'));
        $lines = [
            'Contact: '.(str_contains($contact, '://') ? $contact : 'mailto:'.$contact),
            'Expires: '.now()->addYear()->startOfDay()->utc()->format('Y-m-d\TH:i:s\Z'),
            'Preferred-Languages: tr, en',
            'Canonical: '.config('shop.url').'/.well-known/security.txt',
        ];

        return $this->generatedFile($request, implode("\n", $lines)."\n", 'text/plain; charset=utf-8');
    }
}
