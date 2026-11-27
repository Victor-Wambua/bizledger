@extends('layouts.app')
@section('title','Import preview')
@section('content')
<div class="page-h"><div class="grow"><h1>2. Check the mapping</h1><p>{{ $name }} → {{ $account->name }}</p></div></div>
@if($info['mapping'] && !$info['missing'])
 <div class="banner ok"><div><b>Layout: {{ $info['format_key'] ? ($presets[$info['format_key']]['name'] ?? 'Custom profile') : 'Custom profile' }}</b>Header found on row {{ $info['header_index']+1 }}. Showing the first rows as they will be saved.</div></div>
 <div class="tbl-wrap"><table><thead><tr><th>Date</th><th>Description</th><th>Reference</th><th class="num">Amount</th></tr></thead><tbody>
 @foreach($info['preview'] as $p)@if(isset($p['skipped']))<tr><td colspan="4" class="muted">Row {{ $p['line'] }} skipped (not completed / zero)</td></tr>@else<tr><td>{{ $p['date'] }}</td><td>{{ $p['description'] }}</td><td>{{ $p['reference'] }}</td><td class="num"><x-money :v="$p['amount_minor']" :signed="true"/></td></tr>@endif @endforeach
 </tbody></table></div>
 @foreach($info['problems'] as $pr)<p class="small neg">Line {{ $pr['line'] }}: {{ $pr['reason'] }}</p>@endforeach
 <form method="post" action="{{ route('import.run',$biz) }}" style="margin-top:16px" class="row">@csrf<input type="hidden" name="format_key" value="{{ $info['format_key'] }}"><button class="btn primary" data-testid="run-import">Import these transactions</button><a class="btn" href="{{ route('import',$biz) }}">Cancel</a></form>
@else
 <div class="banner warn"><div><b>We could not recognise this layout</b>@if($info['missing'])Columns not found: {{ implode(', ', $info['missing']) }}. @endif Map the columns below. Date, description and amount are required.</div></div>
 <form class="card" method="post" action="{{ route('import.run',$biz) }}">@csrf
  <p class="small muted">Columns in your file: {{ implode(' · ', array_filter($info['headers'])) }}</p>
  @php($opts = array_values(array_filter($info['headers'])))
  <div class="grid g2" style="gap:12px">
  @foreach(['date'=>'Date column','description'=>'Description column','reference'=>'Reference column (optional)'] as $k=>$l)
   <div class="field"><label for="m-{{ $k }}">{{ $l }}</label><select id="m-{{ $k }}" name="map[{{ $k }}]" @if($k!=='reference') required @endif><option value="">—</option>@foreach($opts as $o)<option>{{ $o }}</option>@endforeach</select></div>
  @endforeach
  <div class="field"><label for="m-df">Date formats (comma separated, PHP style)</label><input id="m-df" name="map[date_formats]" value="Y-m-d,d/m/Y"></div>
  <div class="field"><label for="m-mode">Amounts are</label><select id="m-mode" name="map[amount_mode]"><option value="signed">One signed column</option><option value="debit_credit">Separate debit and credit columns</option><option value="in_out">Separate paid-in and withdrawn columns</option></select></div>
  <div class="field"><label for="m-amt">Signed amount column</label><select id="m-amt" name="map[amount]"><option value="">—</option>@foreach($opts as $o)<option>{{ $o }}</option>@endforeach</select></div>
  <div class="field"><label for="m-d">Debit / withdrawn column</label><select id="m-d" name="map[debit]"><option value="">—</option>@foreach($opts as $o)<option>{{ $o }}</option>@endforeach</select></div>
  <div class="field"><label for="m-c">Credit / paid-in column</label><select id="m-c" name="map[credit]"><option value="">—</option>@foreach($opts as $o)<option>{{ $o }}</option>@endforeach</select></div>
  </div>
  <div class="row"><button class="btn primary">Import with this mapping</button><a class="btn" href="{{ route('import',$biz) }}">Cancel</a></div>
 </form>
@endif
@endsection
