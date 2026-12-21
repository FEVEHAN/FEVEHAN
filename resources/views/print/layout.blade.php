<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>@yield('title')</title>
<style>
/*
 * Print documents (admin.html › Baskı ve PDF Şablonları): the system font,
 * black on white (colour carries no information), the paper size of the
 * document, a row never split over two pages and the table head repeated on
 * every page. QR codes are at least 2 cm.
 */
@page { size: {{ $size }}; margin: 10mm; }
* { box-sizing: border-box; }
html { font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', 'Noto Sans', Arial, sans-serif; color: #000; background: #fff; font-size: 11pt; line-height: 1.4; }
body { margin: 0; }
h1 { font-size: 16pt; margin: 0 0 4mm; letter-spacing: 0; }
h2 { font-size: 12pt; margin: 4mm 0 2mm; break-after: avoid; }
p { margin: 0 0 2mm; }
.sheet { break-after: page; }
.sheet:last-child { break-after: auto; }
.meta { display: flex; justify-content: space-between; gap: 6mm; border-bottom: 0.4mm solid #000; padding-bottom: 2mm; margin-bottom: 3mm; }
.meta strong { font-variant-numeric: tabular-nums; }
table { width: 100%; border-collapse: collapse; }
thead { display: table-header-group; }
tr, img, svg { break-inside: avoid; }
th, td { text-align: start; padding: 1.5mm 1mm; border-bottom: 0.2mm solid #000; vertical-align: top; }
th { font-size: 9pt; text-transform: none; border-bottom-width: 0.4mm; }
td.num, th.num { text-align: end; font-variant-numeric: tabular-nums; }
.mono { font-family: ui-monospace, 'SF Mono', Menlo, Consolas, monospace; }
.flag { border: 0.4mm solid #000; padding: 1mm 2mm; display: inline-block; font-weight: 700; }
.qr { width: 3cm; height: 3cm; }
.qr svg { width: 100%; height: 100%; display: block; }
.note { font-size: 14pt; white-space: pre-line; }
.back { display: flex; flex-direction: column; justify-content: flex-end; min-height: 85mm; text-align: center; }
.toolbar { padding: 4mm; border-bottom: 1px solid #000; }
.toolbar button { font: inherit; padding: 2mm 4mm; border: 1px solid #000; background: #fff; cursor: pointer; }
@media print { .toolbar { display: none; } }
</style>
</head>
<body>
<div class="toolbar"><button type="button" id="print">{{ __('Yazdır') }}</button></div>
@yield('content')
<script nonce="{{ Vite::cspNonce() }}">
document.getElementById('print').addEventListener('click', function () { window.print(); });
window.addEventListener('load', function () { window.print(); });
</script>
</body>
</html>
