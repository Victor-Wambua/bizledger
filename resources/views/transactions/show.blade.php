@extends('layouts.app')
@section('title','Transaction')
@section('content')
<p><a href="{{ route('transactions.index',$biz) }}">← Transactions</a></p>
<div class="page-h"><div class="grow"><h1>{{ $t->description }}</h1><p>{{ $t->posted_on->format('j F Y') }} · {{ $t->account->name }}</p></div><div class="hero-fig"><x-money :v="$t->amount_minor" :signed="true"/></div></div>
@if($locked)<div class="banner info"><div><b><x-icon name="lock"/> Period {{ $t->monthKey() }} is closed</b>Categorisation and corrections are blocked until the period is reopened with approval.</div></div>@endif
@if($reversed)<div class="banner warn"><div><b>This line has been reversed</b>A reversing entry exists. The original is kept for the audit trail.</div></div>@endif
<div class="grid g2">
 <div class="card"><h2 class="dbl">Details</h2>
  <dl class="kv"><dt>Status</dt><dd><x-chip :state="$t->recon_state"/></dd><dt>Category</dt><dd>{{ $t->category?->name ?? 'Uncategorised' }} @if($t->category_source)<span class="xs muted">({{ $t->category_source }})</span>@endif</dd><dt>Reference</dt><dd>{{ $t->reference ?? '—' }}</dd><dt>Kind</dt><dd>{{ $t->kind }}</dd><dt>Origin</dt><dd><span class="demo-tag">{{ $t->origin }}</span></dd>@if($t->transfer_group)<dt>Transfer</dt><dd>Linked between own accounts ({{ $t->transfer_group }})</dd>@endif</dl>
  <p class="xs muted">Description, amount, date and reference are shown exactly as imported. They cannot be edited; use a correction.</p>
  @if($cur->can('transactions.categorise') && !$locked && !$reversed)
  <form method="post" action="{{ route('transactions.categorise',[$biz,$t]) }}" class="row">@csrf
   <label class="sr" for="cat">Category</label><select id="cat" name="category_id" class="sel">@foreach($categories as $c)<option value="{{ $c->id }}" @selected($t->category_id==$c->id)>{{ $c->name }}</option>@endforeach</select>
   <label class="small"><input type="checkbox" name="learn" value="1" checked> Remember this for similar payments</label>
   <button class="btn sm primary">Save category</button></form>
  @endif
  @if($cur->can('transactions.correct') && !$locked && !$reversed && $t->kind!=='reversal')
  <hr style="border:0;border-top:1px solid var(--line);margin:16px 0">
  <div class="row"><button class="btn sm" type="button" data-toggle="f-correct">Correct amount or description</button><button class="btn sm danger" type="button" data-toggle="f-reverse">Reverse</button></div>
  <form id="f-reverse" class="hide stack-sm" method="post" action="{{ route('transactions.reverse',[$biz,$t]) }}" style="margin-top:12px">@csrf
   <div class="field"><label for="rr">Why? (at least 8 characters, saved in the audit log)</label><input id="rr" name="reason" required minlength="8"></div><button class="btn sm danger">Post reversing entry</button></form>
  <form id="f-correct" class="hide" method="post" action="{{ route('transactions.correct',[$biz,$t]) }}" style="margin-top:12px">@csrf
   <p class="small muted">Posts a reversal of this line and a new replacement line. Nothing is overwritten.</p>
   <div class="field"><label for="ca">Correct amount (negative = money out)</label><input id="ca" name="amount" value="{{ number_format($t->amount_minor/100,2,'.','') }}" required></div>
   <div class="field"><label for="cd">Description</label><input id="cd" name="description" value="{{ $t->description }}" required></div>
   <div class="field"><label for="cp">Posting date</label><input id="cp" type="date" name="posted_on" value="{{ now()->toDateString() }}" required></div>
   <div class="field"><label for="cr">Why? (at least 8 characters)</label><input id="cr" name="reason" required minlength="8"></div><button class="btn sm primary">Post correction</button></form>
  @endif
 </div>
 <div class="card"><h2 class="dbl">History</h2>
  <ul class="timeline">
   <li><b>Recorded</b> · {{ $t->created_at->format('j M Y H:i') }} · {{ $t->origin }}</li>
   @foreach($history->reverse() as $h)<li><b>{{ str_replace(['.','_'],' ',$h->action) }}</b> · {{ $h->created_at->format('j M Y H:i') }} · {{ $h->user?->name ?? 'system' }}@if($h->reason)<br><span class="muted">“{{ $h->reason }}”</span>@endif</li>@endforeach
  </ul>
  @if($chain->isNotEmpty())<h3 aria-level="2" style="margin-top:16px">Related entries</h3>@foreach($chain as $c)<div class="task"><a class="grow" href="{{ route('transactions.show',[$biz,$c]) }}">#{{ $c->id }} {{ $c->description }}</a><x-money :v="$c->amount_minor" :signed="true"/></div>@endforeach @endif
  @if($t->raw)<details style="margin-top:12px"><summary class="small">As imported (source row)</summary><pre class="q">{{ json_encode($t->raw, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details>@endif
 </div>
</div>
@endsection
