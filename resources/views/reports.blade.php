@extends('layouts.app')
@section('title','Reports')
@section('content')
@php($tabs=['cash-flow'=>'Cash flow','income-expense'=>'Income & expenses','expense-breakdown'=>'Expense breakdown','outstanding'=>'Outstanding','monthly'=>'Monthly trend'])
<div class="page-h"><div class="grow"><h1>Reports</h1><p>Computed from your transactions; each total links to the records behind it.</p></div>
 <form method="get" class="row"><label class="sr" for="mo">Month</label><select id="mo" name="month" class="sel" data-autosubmit>@foreach($months as $m)<option value="{{ $m }}" @selected($m===$month)>{{ \Illuminate\Support\Carbon::parse($m.'-01')->format('F Y') }}</option>@endforeach</select><noscript><button class="btn sm">Go</button></noscript>
  <span class="chip {{ $locked?'ok':'info' }}">{{ $locked ? '🔒 Closed' : 'Open' }}</span></form></div>
<div class="tabs" role="tablist">@foreach($tabs as $k=>$l)<a role="tab" class="tab" style="text-decoration:none;display:inline-flex;align-items:center" aria-selected="{{ $tab===$k?'true':'false' }}" href="{{ route('reports',[$biz,$k,'month'=>$month]) }}">{{ $l }}</a>@endforeach</div>
@if($tab==='cash-flow')
 <div class="grid g4 keep2" style="margin-bottom:16px">
  <div class="card tight kpi"><div class="l">Opening cash</div><div class="v"><x-money :v="$data['opening_minor']"/></div></div>
  <div class="card tight kpi"><div class="l">Money in</div><div class="v pos" data-testid="cf-in"><x-money :v="$data['in_minor']"/></div></div>
  <div class="card tight kpi"><div class="l">Money out</div><div class="v neg" data-testid="cf-out"><x-money :v="-$data['out_minor']"/></div></div>
  <div class="card tight kpi"><div class="l">Closing cash</div><div class="v" data-testid="cf-close"><x-money :v="$data['closing_minor']"/></div></div>
 </div>
 <p class="small">Transfers between your own accounts (net <x-money :v="$data['transfers_net_minor']"/>) are excluded from in and out. Opening {{ $data['reconciles']?'+':'' }} in + out + transfers = closing: <b>{{ $data['reconciles'] ? '✓ reconciles' : '× does not reconcile' }}</b>. <a href="{{ route('transactions.index',[$biz,'from'=>$from,'to'=>$to]) }}">Reconciles to {{ $data['transactions'] }} transactions · view them</a></p>
 <div class="card"><h2 class="dbl">Weekly cash flow</h2>@include('partials.cashflow-chart',['weekly'=>$data['weekly']])</div>
 <p class="no-print">@if($cur->can('export'))<a class="btn" href="{{ route('export',[$biz,'cash-flow','csv','month'=>$month]) }}">CSV</a> <a class="btn" href="{{ route('export',[$biz,'cash-flow','xlsx','month'=>$month]) }}">Excel</a> <a class="btn" href="{{ route('export',[$biz,'cash-flow','pdf','month'=>$month]) }}">PDF</a>@endif</p>
@elseif($tab==='income-expense')
 <div class="tbl-wrap tbl-fit"><table><thead><tr><th>Category</th><th class="num">Income</th><th class="num">Expense</th><th class="num hide-m">Transactions</th></tr></thead><tbody>
 @foreach($data['categories'] as $c)<tr><td>{{ $c['category'] }}</td><td class="num">@if($c['income_minor'])<x-money :v="$c['income_minor']"/>@endif</td><td class="num">@if($c['expense_minor'])<x-money :v="$c['expense_minor']"/>@endif</td><td class="num hide-m">{{ $c['count'] }}</td></tr>@endforeach
 <tr class="total"><td>Total</td><td class="num" data-testid="ie-income"><x-money :v="$data['income_minor']"/></td><td class="num" data-testid="ie-expense"><x-money :v="$data['expense_minor']"/></td><td class="num hide-m">{{ $data['transactions'] }}</td></tr>
 <tr class="total"><td>Profit estimate</td><td class="num" colspan="2" data-testid="ie-profit"><x-money :v="$data['profit_estimate_minor']" :signed="true"/></td><td class="hide-m"></td></tr></tbody></table></div>
 <p class="small"><a href="{{ route('transactions.index',[$biz,'from'=>$from,'to'=>$to]) }}">Reconciles to {{ $data['transactions'] }} transactions · view them</a> (transfers excluded)</p>
 <div class="card" style="margin-top:12px"><h2 class="dbl">Assumptions behind the profit estimate</h2><ul>@foreach($data['assumptions'] as $a)<li>{{ $a }}</li>@endforeach</ul></div>
 <p class="no-print">@if($cur->can('export'))<a class="btn" href="{{ route('export',[$biz,'income-expense','csv','month'=>$month]) }}">CSV</a> <a class="btn" href="{{ route('export',[$biz,'income-expense','xlsx','month'=>$month]) }}">Excel</a> <a class="btn" href="{{ route('export',[$biz,'income-expense','pdf','month'=>$month]) }}">PDF</a>@endif</p>
@elseif($tab==='expense-breakdown')
 <div class="card"><h2 class="dbl">Where the money went · {{ $data['from'] }} to {{ $data['to'] }}</h2>
 @forelse($data['rows'] as $r)<div class="bar-row"><span>{{ $r['category'] }}</span><div class="bar" aria-hidden="true"><i style="width:{{ $r['share_pct'] }}%"></i></div><span class="num"><x-money :v="$r['expense_minor']"/> · {{ $r['share_pct'] }}%</span>
  <span class="xs muted" style="grid-column:1/-1">{{ $r['change_minor']>0?'▲ up':($r['change_minor']<0?'▼ down':'no change') }} @if($r['change_minor']!=0)<x-money :v="abs($r['change_minor'])"/>@endif vs {{ $data['previous_from'] }}–{{ $data['previous_to'] }} (<x-money :v="$r['previous_minor']"/>)</span></div>
 @empty<p class="muted">No expenses in this period.</p>@endforelse
 <p class="small">Total <b><x-money :v="$data['total_minor']"/></b> · <a href="{{ route('transactions.index',[$biz,'from'=>$from,'to'=>$to]) }}">view records</a></p></div>
@elseif($tab==='outstanding')
 <div class="grid g4 keep2" style="margin-bottom:16px">@foreach($data['buckets'] as $b=>$v)<div class="card tight kpi"><div class="l">{{ $b==='current'?'Not yet due':$b.' days late' }}</div><div class="v"><x-money :v="$v"/></div></div>@endforeach</div>
 <div class="tbl-wrap tbl-fit"><table><thead><tr><th>Invoice</th><th>Customer</th><th>Due</th><th class="num">Days late</th><th class="num">Outstanding</th></tr></thead><tbody>
 @forelse($data['rows'] as $r)<tr><td><a href="{{ route('invoices.show',[$biz,$r['invoice']]) }}">{{ $r['number'] }}</a></td><td>{{ $r['customer'] }}</td><td>{{ $r['due'] }}</td><td class="num">{{ $r['days_late'] }}</td><td class="num"><x-money :v="$r['outstanding_minor']"/></td></tr>@empty<tr><td colspan="5" class="muted">Nothing outstanding.</td></tr>@endforelse
 <tr class="total"><td colspan="4">Total outstanding</td><td class="num"><x-money :v="$data['total_minor']"/></td></tr></tbody></table></div>
 <p class="no-print">@if($cur->can('export'))<a class="btn" href="{{ route('export',[$biz,'outstanding','csv']) }}">CSV</a> <a class="btn" href="{{ route('export',[$biz,'outstanding','pdf']) }}">PDF</a>@endif</p>
@else
 <div class="tbl-wrap tbl-fit"><table><thead><tr><th>Month</th><th class="num">Income</th><th class="num">Expenses</th><th class="num">Net</th><th class="num">Income vs prior</th><th class="num">Expenses vs prior</th></tr></thead><tbody>
 @foreach($data['months'] as $m)<tr><td>{{ $m['label'] }}</td><td class="num"><x-money :v="$m['income_minor']"/></td><td class="num"><x-money :v="$m['expense_minor']"/></td><td class="num"><x-money :v="$m['net_minor']" :signed="true"/></td><td class="num">{{ $m['income_change_pct']!==null ? $m['income_change_pct'].'%' : '—' }}</td><td class="num">{{ $m['expense_change_pct']!==null ? $m['expense_change_pct'].'%' : '—' }}</td></tr>@endforeach</tbody></table></div>
 <p class="small muted">Trends compare calendar months on a cash basis; the current month is partial.</p>
@endif
@endsection
