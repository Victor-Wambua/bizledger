@extends('layouts.app')
@section('title','Import result')
@section('content')
<div class="page-h"><div class="grow"><h1>3. Import result</h1><p>{{ $batch->filename }} → {{ $batch->account->name }} · {{ $batch->created_at->format('j M Y H:i') }}</p></div></div>
<div class="grid g4 keep2" style="margin-bottom:16px">
 <div class="card tight kpi"><div class="v" data-testid="rows-new">{{ $batch->rows_new }}</div><div class="l">New transactions</div></div>
 <div class="card tight kpi"><div class="v" data-testid="rows-dup">{{ $batch->rows_duplicate }}</div><div class="l">Duplicates skipped</div></div>
 <div class="card tight kpi"><div class="v">{{ $batch->rows_failed }}</div><div class="l">Rows with problems</div></div>
 <div class="card tight kpi"><div class="v">{{ $batch->rows_total }}</div><div class="l">Rows read</div></div>
</div>
<div class="row" style="margin-bottom:16px"><a class="btn primary" href="{{ route('categorise',$biz) }}">Review categories</a><a class="btn" href="{{ route('reconcile',$biz) }}">Reconcile</a><a class="btn" href="{{ route('transactions.index',$biz) }}">All transactions</a></div>
@if($batch->problems)<div class="card"><h2 class="dbl">Skipped or failed rows</h2>@foreach($batch->problems as $p)<p class="small">Line {{ $p['line'] }}: {{ $p['reason'] }}</p>@endforeach</div>@endif
@endsection
