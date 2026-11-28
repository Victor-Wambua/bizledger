@extends('layouts.app')
@section('title','Home')
@section('content')
<div class="page-h"><div class="grow"><h1>Home</h1><p>{{ now()->format('l j F Y') }}</p></div>
 @if($cur->can('transactions.cash'))<button class="btn primary sale-cta" type="button" data-dialog="dlg-sale" data-testid="record-sale"><x-icon name="plus"/>Record a cash sale</button>@endif
 @if($cur->can('import.run'))<a class="btn" href="{{ route('import',$biz) }}">Import statement</a>@endif</div>
<div class="qa only-m">
 <button class="btn" type="button" data-open-sheet="capture"><x-icon name="cam"/>Capture</button>
 <a class="btn" href="{{ route('reconcile',$biz) }}"><x-icon name="check"/>Approve @if($needs['reconcile'])({{ $needs['reconcile'] }})@endif</a>
 <a class="btn" href="{{ route('assistant',$biz) }}"><x-icon name="chat"/>Ask</a>
</div>
@if(!$has)
 <div class="card"><div class="empty"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M4 20h16"/></svg><h2>No transactions yet</h2><p>Import a bank or M-Pesa statement to see your cash position.</p>@if($cur->can('import.run'))<a class="btn primary" href="{{ route('import',$biz) }}">Import your first statement</a>@endif</div></div>
@else
<div class="grid gd1" style="margin-bottom:16px">
 <div class="card"><h2 class="dbl">Cash today</h2><div class="hero-fig" data-testid="cash-total"><x-money :v="$pos['total_minor']"/></div>
  @foreach($pos['accounts'] as $a)<div class="acct"><span>{{ $a['account']->name }}</span><x-money :v="$a['balance_minor']"/></div>@endforeach</div>
 <div class="card"><h2 class="dbl">This month so far</h2>
  <div class="kpi"><div class="l">Money in</div><div class="v pos"><x-money :v="$mtd['income_minor']"/></div></div>
  <div class="kpi" style="margin-top:8px"><div class="l">Money out</div><div class="v neg"><x-money :v="$mtd['expense_minor']"/></div></div>
  <div class="kpi" style="margin-top:8px"><div class="l">Estimated surplus</div><div class="v"><x-money :v="$mtd['profit_estimate_minor']" :signed="true"/></div></div>
  <p class="xs muted" style="margin-top:8px">Transfers between your accounts excluded. <a href="{{ route('transactions.index',[$biz,'from'=>$month_start,'to'=>$today]) }}">{{ $mtd['transactions'] }} transactions</a></p></div>
 <div class="card"><h2 class="dbl">Customers owe you</h2><div class="hero-fig" style="font-size:2rem"><x-money :v="$owed['total_minor']"/></div>
  <p class="small muted">{{ count($owed['rows']) }} open invoices · {{ $info['invoices_overdue'] }} overdue. Draft invoices are not counted.</p><a href="{{ route('invoices.index',[$biz,'status'=>'overdue']) }}">See overdue invoices</a></div>
</div>
<div class="grid gd2">
 <div class="card"><div class="card-h"><h2 class="grow">Cash flow, last 10 weeks</h2></div>
  @include('partials.cashflow-chart',['weekly'=>$weekly])
 </div>
 <div class="card"><h2 class="dbl">Needs you</h2>
  <div class="task"><span class="grow">Transactions to review <br><span class="xs muted">Proposed matches waiting for you · {{ $needs['unmatched'] }} unmatched lines</span></span><span class="chip {{ $needs['reconcile'] ? 'warn' : 'ok' }}">{{ $needs['reconcile'] ?: 'None' }}</span><a class="btn sm" href="{{ route('reconcile',$biz) }}">Review</a></div>
  <div class="task"><span class="grow">Uncategorised <br><span class="xs muted">Teach BizLedger once, it remembers</span></span><span class="chip {{ $needs['categorise'] ? 'warn' : 'ok' }}">{{ $needs['categorise'] ?: 'None' }}</span><a class="btn sm" href="{{ route('categorise',$biz) }}">Sort</a></div>
  <div class="task"><span class="grow">Overdue invoices</span><span class="chip {{ $needs['overdue'] ? 'bad' : 'ok' }}">{{ $needs['overdue'] ?: 'None' }}</span><a class="btn sm" href="{{ route('invoices.index',[$biz,'status'=>'overdue']) }}">Open</a></div>
  @if($needs['approvals'])<div class="task"><span class="grow">Waiting for approval</span><span class="chip warn">{{ $needs['approvals'] }}</span><a class="btn sm" href="{{ route('reconcile',$biz) }}">Open</a></div>@endif
  @if($info['expenses_without_receipt'])<div class="task"><span class="grow">Expenses without a receipt</span><span class="chip info">{{ $info['expenses_without_receipt'] }}</span><a class="btn sm" href="{{ route('expenses.index',$biz) }}">Open</a></div>@endif
  @if($needs['open_month'])<div class="task"><span class="grow">No period is closed yet</span><span class="chip info">Info</span>@if($cur->can('periods.lock'))<a class="btn sm" href="{{ route('settings',[$biz,'periods']) }}">Periods</a>@endif</div>@endif
 </div>
</div>
@endif
@if($cur->can('transactions.cash') && $accounts->isNotEmpty())
<dialog id="dlg-sale" class="sale" aria-labelledby="sale-h"><form method="post" action="{{ route('transactions.cash',$biz) }}" data-validate>@csrf
 <div class="dh"><h2 id="sale-h">Record a cash sale</h2><button type="button" class="icon-btn" data-close-dialog aria-label="Close"><x-icon name="x"/></button></div>
 <div class="db">
  <input type="hidden" name="direction" value="in">
  <div class="field"><label for="cs-amt">Amount received ({{ $biz->currency }})</label><input id="cs-amt" class="big-amt" name="amount" inputmode="decimal" autocomplete="off" pattern="[0-9][0-9,]*(\.[0-9]{1,2})?" title="Numbers only, for example 1250 or 1,250.50" required placeholder="0.00"></div>
  <div class="field"><label for="cs-desc">What was sold</label><input id="cs-desc" name="description" value="Cash sale" required maxlength="200" autocomplete="off"></div>
  @if($cashAccount)<input type="hidden" name="account_id" value="{{ $cashAccount->id }}"><p class="xs muted">Goes into {{ $cashAccount->name }}, dated today. You can categorise it later.</p>
  @else<div class="field"><label for="cs-acct">Into which account</label><select id="cs-acct" name="account_id">@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>@endif
  <input type="hidden" name="date" value="{{ $today }}">
  @if($incomeCategories->isNotEmpty())<div class="field"><label for="cs-cat">Category</label><select id="cs-cat" name="category_id"><option value="">Decide later</option>@foreach($incomeCategories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>@endif
 </div>
 <div class="df"><button type="button" class="btn" data-close-dialog>Cancel</button><button class="btn primary">Save sale</button></div></form></dialog>
@endif
@endsection
