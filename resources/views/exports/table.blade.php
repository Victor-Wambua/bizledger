<!doctype html><html><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#14282A}h1{font-size:16px;border-bottom:3px double #9A5A12;padding-bottom:4px}table{border-collapse:collapse;width:100%}th{background:#EFE9DB;text-align:left;padding:4px;border-bottom:1px solid #857C66}td{padding:4px;border-bottom:1px solid #D9D1BF}.f{margin-top:12px;color:#465A5D}</style></head>
<body><h1>{{ $title }}</h1><p>{{ $biz->name }} · generated {{ now()->format('j M Y H:i') }}</p>
<table><thead><tr>@foreach($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>@foreach($rows as $r)<tr>@foreach($r as $c)<td>{{ $c }}</td>@endforeach</tr>@endforeach</tbody></table>
<p class="f">Computed from recorded transactions on a cash basis. Profit figures are estimates, not statutory accounts.</p></body></html>
