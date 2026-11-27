@extends('layouts.app')
@section('title',$inv->number)
@section('content')
<p><a href="{{ route('invoices.index',$biz) }}">← Invoices</a></p>
<div class="page-h"><div class="grow"><h1>{{ $inv->number }} · {{ $inv->customer->name }}</h1><p>Issued {{ $inv->issue_date->format('j M Y') }} · due {{ $inv->due_date->format('j M Y') }}</p></div><x-chip :state="$inv->displayStatus()"/></div>
<div class="grid g2">
 <div class="card"><h2 class="dbl">Lines</h2><div class="tbl-wrap"><table><thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit</th><th class="num">Amount</th></tr></thead><tbody>
 @foreach($inv->items as $it)<tr><td>{{ $it->description }}</td><td class="num">{{ $it->quantity }}</td><td class="num"><x-money :v="$it->unit_minor"/></td><td class="num"><x-money :v="$it->quantity*$it->unit_minor"/></td></tr>@endforeach
 <tr class="total"><td colspan="3">Total</td><td class="num"><x-money :v="$inv->total_minor"/></td></tr></tbody></table></div>
 <dl class="kv" style="margin-top:12px"><dt>Paid</dt><dd data-testid="paid"><x-money :v="$inv->paidMinor()"/></dd><dt>Outstanding</dt><dd data-testid="outstanding"><x-money :v="$inv->outstandingMinor()"/></dd></dl>
 @if($inv->void_reason)<p class="small muted">Voided: {{ $inv->void_reason }}</p>@endif
 <div class="row">
  @if($inv->status==='draft' && $cur->can('invoices.manage'))<form method="post" action="{{ route('invoices.send',[$biz,$inv]) }}">@csrf<button class="btn primary">Mark as sent</button></form>@endif
  <a class="btn" href="{{ route('customers.statement',[$biz,$inv->customer]) }}">Customer statement</a>
  @if($inv->status!=='void' && $cur->can('invoices.manage') && $inv->paidMinor()===0)<button class="btn danger" type="button" data-toggle="f-void">Void</button>@endif
 </div>
 <form id="f-void" class="hide" method="post" action="{{ route('invoices.void',[$biz,$inv]) }}" style="margin-top:12px">@csrf<div class="field"><label for="vr">Reason (8+ characters)</label><input id="vr" name="reason" required minlength="8"></div><button class="btn sm danger">Void invoice</button></form>
 </div>
 <div class="card"><h2 class="dbl">Matched payments</h2>
  @forelse($allocs as $a)<div class="task"><span class="grow"><a href="{{ route('transactions.show',[$biz,$a->transaction]) }}">{{ $a->transaction->description }}</a><br><span class="xs muted">{{ $a->transaction->posted_on->format('j M Y') }} @if($a->amount_minor<0)· reversed @endif</span></span><x-money :v="$a->amount_minor" :signed="true"/></div>@empty<p class="muted">No payments matched yet.</p>@endforelse
 </div>
</div>
@endsection
