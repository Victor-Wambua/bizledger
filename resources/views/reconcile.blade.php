@extends('layouts.app')
@section('title','Reconcile')
@section('content')
<div class="page-h"><div class="grow"><h1>Reconcile</h1><p>Statement lines are never edited. You decide each match; every decision is audited and can be undone.</p></div>
 @if($cur->can('reconcile.propose'))<form method="post" action="{{ route('reconcile.scan',$biz) }}">@csrf<button class="btn" data-testid="run-matching">Run matching</button></form>@endif</div>
@if($pending->isNotEmpty() && $cur->can('approvals.decide.match'))
<div class="card" style="margin-bottom:16px"><h2 class="dbl">Waiting for your approval</h2>
 @foreach($pending as $a)<form method="post" action="{{ route('approvals.decide',[$biz,$a]) }}" class="task task-wrap">@csrf<span class="grow">Match #{{ $a->payload['match_id'] }} proposed by {{ $a->requester->name }}</span><input name="note" class="sel" required minlength="8" placeholder="Note (8+ characters)" aria-label="Decision note"><button class="btn sm primary" name="decision" value="approve">Approve</button><button class="btn sm" name="decision" value="decline">Decline</button></form>@endforeach</div>
@endif
<div class="tabs" role="tablist">
 @foreach(['review'=>'Needs review','unmatched'=>'Unmatched','matched'=>'Matched'] as $k=>$l)<a role="tab" class="tab" style="text-decoration:none;display:inline-flex;align-items:center" aria-selected="{{ $tab===$k?'true':'false' }}" href="{{ route('reconcile',[$biz,'tab'=>$k]) }}">{{ $l }} <span class="chip neutral" style="margin-left:6px" data-testid="count-{{ $k }}">{{ $counts[$k] }}</span></a>@endforeach
</div>
<div class="recon @if(request('t')) has-sel @endif">
 <div class="rlist" aria-label="Transactions">
  @forelse($list as $t)
   <a class="ritem" style="text-decoration:none;color:inherit" href="{{ route('reconcile',[$biz,'tab'=>$tab,'t'=>$t->id]) }}" @if($sel && $sel->id===$t->id) aria-current="true" @endif>
    <span class="r1"><span>{{ \Illuminate\Support\Str::limit($t->description,34) }}</span><x-money :v="$t->amount_minor" :signed="true"/></span>
    <span class="xs muted">{{ $t->posted_on->format('j M') }} · {{ $t->account->name }}</span>
   </a>
  @empty
   <div class="empty"><h2>Nothing left in this list</h2></div>
  @endforelse
 </div>
 <div class="rdetail card">
  @if($sel)
   <a class="back-m btn sm ghost" href="{{ route('reconcile',[$biz,'tab'=>$tab]) }}"><x-icon name="back"/> Back</a>
   <div class="ev">
    <div class="evcard"><h3 aria-level="2">Statement line (unchanged)</h3><b>{{ $sel->description }}</b><br><span class="small muted">{{ $sel->posted_on->format('j M Y') }} · {{ $sel->account->name }} · ref {{ $sel->reference ?? '—' }}</span><div class="hero-fig" style="font-size:1.8rem;margin-top:8px"><x-money :v="$sel->amount_minor" :signed="true"/></div></div>
    @if($best && ($tg = $targets[$best->id] ?? null))
     <div class="evcard"><h3 aria-level="2">Candidate · <x-chip :state="$best->state==='confirmed'?'confirmed':$band($best->score)"/> <span class="muted">{{ $best->score }}/100</span></h3>
      @if($best->target_type==='invoice')<b>Invoice {{ $tg->number }} · {{ $tg->customer->name }}</b><br><span class="small muted">Due {{ $tg->due_date->format('j M Y') }} · total <x-money :v="$tg->total_minor"/> · outstanding <x-money :v="$tg->outstandingMinor()"/></span>
      @elseif($best->target_type==='expense')<b>Expense · {{ $tg->vendor }}</b><br><span class="small muted">{{ $tg->expense_date->format('j M Y') }} · <x-money :v="$tg->amount_minor"/></span>
      @else<b>Possible duplicate of #{{ $tg->id }}</b><br><span class="small muted">{{ $tg->posted_on->format('j M') }} {{ $tg->posted_time }} · {{ $tg->description }} · ref {{ $tg->reference }}</span>@endif</div>
    @else
     <div class="evcard"><h3 aria-level="2">Candidate</h3><p class="muted">@if($sel->recon_state==='matched')Resolved manually or as a transfer.@else No candidate found. Resolve it below.@endif</p></div>
    @endif
   </div>
   @if($best)<h3 aria-level="2" style="margin-top:16px">Why this score</h3><ul class="chk">@foreach($best->breakdown as $c)<li><span class="g {{ $c['status'] }}" aria-hidden="true">{{ ['ok'=>'✓','warn'=>'!','bad'=>'×'][$c['status']] ?? '' }}</span><span class="grow">{{ $c['label'] }} @if($c['note'])<span class="muted">· {{ $c['note'] }}</span>@endif</span><span class="muted">{{ $c['points'] }}/{{ $c['max'] }}</span></li>@endforeach</ul>@endif
   @php($open = $matches->first(fn($m)=>in_array($m->state,['proposed','pending_approval'])))
   @if($open && $open->state==='proposed' && $cur->can('reconcile.propose'))
   <div class="actions">
    @if($open->target_type==='transaction')
      @if($cur->can('reconcile.approve'))<button class="btn danger" type="button" data-toggle="f-dup">Flag as duplicate</button>@endif
      <form method="post" action="{{ route('reconcile.reject',[$biz,$open]) }}" class="inline-form">@csrf<button class="btn primary" data-key="r">Genuine second payment</button></form>
    @else
      <form method="post" action="{{ route('reconcile.confirm',[$biz,$open]) }}" class="inline-form">@csrf<button class="btn primary" data-key="a" data-testid="approve-match">@if($cur->can('reconcile.approve'))Approve match <kbd>A</kbd>@else Send to accountant @endif</button></form>
      <form method="post" action="{{ route('reconcile.reject',[$biz,$open]) }}" class="inline-form">@csrf<button class="btn" data-key="r">Not a match <kbd>R</kbd></button></form>
    @endif
   </div>
   <form id="f-dup" class="hide stack-sm" method="post" action="{{ route('reconcile.duplicate',[$biz,$open]) }}" style="margin-top:12px">@csrf<div class="field"><label for="dr">Reason (8+ characters)</label><input id="dr" name="reason" required minlength="8"></div><button class="btn sm danger">Post reversing entry for this line</button></form>
   @elseif($open && $open->state==='pending_approval')<p class="chip warn" style="margin-top:12px">Awaiting accountant approval</p>
   @endif
   @php($conf = $matches->first(fn($m)=>$m->state==='confirmed'))
   @if($conf && $cur->can('reconcile.approve'))
    <button class="btn sm" type="button" data-toggle="f-undo" style="margin-top:12px">Undo this match</button>
    <form id="f-undo" class="hide" method="post" action="{{ route('reconcile.undo',[$biz,$conf]) }}" style="margin-top:12px">@csrf<div class="field"><label for="ur">Why? (8+ characters)</label><input id="ur" name="reason" required minlength="8"></div><button class="btn sm danger">Undo by reversal</button></form>
   @endif
   @if($sel->recon_state!=='matched' && $cur->can('reconcile.approve'))
    <hr style="border:0;border-top:1px solid var(--line);margin:16px 0"><h3 aria-level="2">Resolve manually</h3>
    @if($sel->amount_minor > 0 && $openInvoices->isNotEmpty())
    <form method="post" action="{{ route('reconcile.link',[$biz,$sel]) }}" class="row" style="margin:8px 0">@csrf<label class="sr" for="li">Invoice</label><select id="li" name="invoice_id" class="sel">@foreach($openInvoices as $i)<option value="{{ $i->id }}">{{ $i->number }} · {{ $i->customer->name }} · owes {{ \App\Support\Money::fmt($i->outstandingMinor()) }}</option>@endforeach</select><label class="sr" for="la">Amount</label><input id="la" name="amount" class="sel" size="10" required value="{{ number_format($sel->amount_minor/100,2,'.','') }}"><button class="btn sm">Link to invoice</button></form>
    @endif
    @foreach($otherAccountTx as $o)<form method="post" action="{{ route('reconcile.transfer',[$biz,$sel]) }}" class="row" style="margin:8px 0">@csrf<input type="hidden" name="other_id" value="{{ $o->id }}"><span class="small grow">Same amount in {{ $o->account->name }} on {{ $o->posted_on->format('j M') }}: {{ \Illuminate\Support\Str::limit($o->description,30) }}</span><button class="btn sm">Link as transfer</button></form>@endforeach
    <form method="post" action="{{ route('reconcile.classify',[$biz,$sel]) }}" class="row" style="margin:8px 0">@csrf<label class="sr" for="cc">Category</label><select id="cc" name="category_id" class="sel">@foreach($categories->where('kind','!=','transfer') as $c)<option value="{{ $c->id }}" @selected($sel->amount_minor>0 ? $c->name==='Sales' : $c->name==='Other expense')>{{ $c->name }}</option>@endforeach</select><label class="sr" for="cn">Note</label><input id="cn" name="note" class="sel" required minlength="4" placeholder="e.g. cash sale, owner top-up"><button class="btn sm">Record without a match</button></form>
   @endif
  @else<div class="empty"><h2>Nothing selected</h2></div>@endif
 </div>
</div>
@endsection
