<!doctype html>
<html lang="ms"><head><meta charset="utf-8"><title>@yield('report-title')</title>
<style>
@page { size:A4 landscape; margin:25pt 31pt 38pt; }
body { font-family:"DejaVu Sans",sans-serif; font-size:9pt; color:#283647; padding:0; margin:0; }
.header { background:#f5f8fc url("data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABgAAAAUCAIAAAAY12rUAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAKElEQVQ4jWN8+e4rAzUACwMDAw8XO+UGMVFuxKhBowaNGjRq0DA1CAAN+AMTmSUnOgAAAABJRU5ErkJggg==") repeat; border:1pt solid #dde3ea; border-left:3pt solid #315f8d; padding:11pt; margin-bottom:12pt; }
.brand { color:#315f8d; font-weight:bold; font-size:9pt; margin:0; }
h1 { font-size:21pt; margin:7pt 0; }
.context { font-size:9pt; margin:3pt 0; }
.report-scope-field { margin:2pt 0; overflow-wrap:break-word; word-wrap:break-word; }
table.report-scope td { width:50%; padding:2pt 7pt 2pt 0; border:0; vertical-align:top; }
h2 { font-size:12pt; margin:14pt 0 6pt; page-break-after:avoid; }
table { border-collapse:collapse; width:100%; table-layout:fixed; }
th,td { border-bottom:0.5pt solid #dde3ea; padding:6pt 7pt; vertical-align:middle; overflow-wrap:break-word; word-wrap:break-word; }
th { text-align:left; font-weight:bold; }
thead { display:table-header-group; }
thead th { background:#edf2f8; border-top:0.5pt solid #dde3ea; }
tbody tr { page-break-inside:avoid; }
.summary-keep { page-break-inside:avoid; }
table.financial-grid, table.summary-grouped { table-layout:auto; }
table.financial-grid.summary-only th, table.financial-grid.summary-only td { padding-top:4.5pt; padding-bottom:4.5pt; }
td.numeric { white-space:nowrap; overflow-wrap:normal; word-wrap:normal; font-size:8.5pt; }
thead .section-title { font-size:12pt; background:white; padding-top:10pt; border-top:0; color:#283647; }
.numeric { text-align:right; padding-left:5pt; padding-right:5pt; }
.reference { color:#244f9e; background:#f1f5fc; }
thead .reference,.total .reference{ background:#dce7fa; }
.negative { color:#a4332b; }
.total td,.total th { background:#edf0f3; font-weight:bold; }
.os-open th,.os-open td { background:#edf4fb; font-weight:bold; }
.os-open .reference { background:#e1ebfc; }
.detail th,.detail td { background:#f8fafc; font-weight:normal; }
.detail .reference{background:#f1f5fc;}
.detail th { padding-left:15pt; }
.detail-heading th { background:#edf0f3; }
.cards { margin:0 0 11pt; }
.cards td { border:0; padding:0; vertical-align:top; }
.card { border:0.5pt solid #dde3ea; border-left:3pt solid #2956aa; padding:10pt; }
.card.final { border-left-color:#08746d; }
.card b{font-size:17pt;color:#244f9e;display:block;padding-top:4pt;}
.card.final b{color:#086d67;}
.legend { color:#627084; font-size:8pt; margin-top:8pt; }
.notice { font-size:9pt; color:#627084; margin:8pt 0; }
.footer { position:fixed; bottom:-24pt; left:0; right:0; border-top:0.5pt solid #dde3ea; padding-top:4pt; color:#627084; font-size:8pt;}
</style></head><body>
<div class="footer">Sistem ABM · JPNT | @yield('report-title') | Kitaran ABM {{ $cycle->tahun }}</div>
<div class="header"><p class="brand">SISTEM ABM · JPNT</p><h1>@yield('report-title')</h1><div class="context">@yield('report-context')</div></div>
@yield('report-body')
</body></html>