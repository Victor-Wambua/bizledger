@extends('layouts.app')
@section('title','Import')
@section('content')
<div class="page-h"><div class="grow"><h1>Import a statement</h1><p>CSV or Excel (.xlsx), up to 10 MB. BizLedger recognises supported layouts and shows you a preview before anything is saved.</p></div></div>
@if(!$cur->can('import.run'))<div class="banner info"><div>Your role cannot import statements.</div></div>@else
<div class="grid g2">
<form class="card" method="post" action="{{ route('import.preview',$biz) }}" enctype="multipart/form-data" data-validate>@csrf
 <h2 class="dbl">1. Choose a file</h2>
 <div class="field"><label for="account">Import into account</label><select id="account" name="account_id" required>@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} ({{ str_replace('_',' ',$a->kind) }})</option>@endforeach</select></div>
 <div class="field"><label for="file">Statement file</label><input id="file" type="file" name="file" accept=".csv,.txt,.xlsx" required><span class="hint">PDF statements are not supported yet.</span></div>
 <div class="field"><label for="fk">Layout</label><select id="fk" name="format_key"><option value="">Detect automatically</option>@foreach($presets as $k=>$p)<option value="{{ $k }}">{{ $p['name'] }}</option>@endforeach</select></div>
 @if($profiles->isNotEmpty())<div class="field"><label for="pf">Or use your saved mapping profile</label><select id="pf" name="profile_id"><option value="">None</option>@foreach($profiles as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>@endif
 <button class="btn primary">Preview</button>
</form>
<div class="card"><h2 class="dbl">Try with synthetic samples</h2><p class="small muted">Invented statements in the three supported layouts. Download one, then import it above.</p>
 @foreach($presets as $k=>$p)<div class="task"><span class="grow">{{ $p['name'] }}</span><a class="btn sm" href="{{ route('import.sample',[$biz,$k]) }}">Download</a></div>@endforeach
 <p class="xs muted">Duplicate protection: the same file cannot be imported twice, and rows already imported from an overlapping statement are skipped and listed.</p></div>
</div>
@endif
<div class="card" style="margin-top:16px"><h2 class="dbl">Recent imports</h2>
<div class="tbl-wrap tbl-cards"><table><thead><tr><th>When</th><th>File</th><th>Account</th><th class="num">New</th><th class="num">Duplicates</th><th class="num">Failed</th></tr></thead><tbody>
@forelse($batches as $b)<tr><td class="c-meta">{{ $b->created_at->format('j M Y, H:i') }}</td><td class="c-desc"><a href="{{ route('import.batch',[$biz,$b]) }}">{{ $b->filename }}</a></td><td class="c-meta">{{ $b->account->name }}</td><td class="c-meta only-m">{{ $b->rows_new }} new · {{ $b->rows_duplicate }} duplicates · {{ $b->rows_failed }} failed</td><td class="num hide-m">{{ $b->rows_new }}</td><td class="num hide-m">{{ $b->rows_duplicate }}</td><td class="num hide-m">{{ $b->rows_failed }}</td></tr>
@empty<tr><td colspan="6" class="muted">Nothing imported yet.</td></tr>@endforelse</tbody></table></div></div>
@endsection
