@props(['data'])
@php
    /*
     * Structured data (schema.org) as indented JSON (shell.py › jsonld):
     * two-space indent, Unicode and slashes as they are, and "</" written
     * "<\/" so a value can never close the script element early. Inline
     * JSON-LD is not executed: it needs no CSP nonce.
     */
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $json = preg_replace_callback('/^ +/m', fn (array $indent): string => str_repeat(' ', intdiv(strlen($indent[0]), 2)), $json);
    $json = new \Illuminate\Support\HtmlString(str_replace('</', '<\/', $json));
@endphp
<script type="application/ld+json">
{{ $json }}
</script>
