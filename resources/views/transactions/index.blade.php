@extends('layouts.app')
@section('title','Transactions')
@section('content')
<div class="page-h"><div class="grow"><h1>Transactions</h1><p><span data-testid="tx-count">{{ $count }}</span> shown · net <x-money :v="$net" :signed="true"/></p></div>
 @if($cur->can('transactions.cash'))<button class="btn" type="button" data-dialog="dlg-cash">Add cash entry</button>@endif
 @if($cur->can('export'))<a class="btn" href="{{ route('export',[$biz,'transactions','csv']+request()->query()) }}">Export CSV</a><a class="btn" href="{{ route('export',[$biz,'transactions','xlsx']+request()->query()) }}">Excel</a>@endif</div>
<form class="filters" method="get" role="search" aria-label="Filter transactions">
 <input class="sel" style="min-width:200px" type="search" name="q" value="{{ request('q') }}" placeholder="Search description or reference" aria-label="Search">
 <select class="sel" name="account" aria-label="Account"><option value="">All accounts</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(request('account')==$a->id)>{{ $a->name }}</option>@endforeach</select>
 <select class="sel" name="state" aria-label="Reconciliation"><option value="">Any status</option>@foreach(['matched'=>'Matched','needs_review'=>'Needs review','unmatched'=>'Unmatched'] as $k=>$v)<option value="{{ $k }}" @selected(request('state')==$k)>{{ $v }}</option>@endforeach</select>
 <select class="sel" name="category" aria-label="Category"><option value="">Any category</option><option value="none" @selected(request('category')=='none')>Uncategorised</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category')==$c->id)>{{ $c->name }}</option>@endforeach</select>
 <input class="sel" type="month" name="month" value="{{ request('month') }}" aria-label="Month">
 <button class="btn sm">Filter</button>@if(request()->query())<a class="btn sm ghost" href="{{ route('transactions.index',$biz) }}">Clear</a>@endif
</form>
<div class="tbl-wrap tbl-cards"><table><thead><tr><th>Date</th><th>Description</th><th>Account</th><th>Category</th><th>Status</th><th class="num">Amount</th></tr></thead><tbody>
@forelse($rows as $t)
<tr>
 <td class="c-meta">{{ $t->posted_on->format('j M Y') }}</td>
 <td class="c-desc"><a href="{{ route('transactions.show',[$biz,$t]) }}">{{ $t->description }}</a>@if($t->reversed) <span class="chip neutral">Reversed</span>@endif @if($t->kind==='reversal') <span class="chip neutral">Reversal</span>@endif<br><span class="xs muted">{{ $t->reference }}</span></td>
 <td class="c-meta hide-m">{{ $t->account->name }}</td>
 <td class="c-meta">{{ $t->category?->name ?? 'Uncategorised' }}</td>
 <td class="c-meta hide-m"><x-chip :state="$t->recon_state"/></td>
 <td class="num"><x-money :v="$t->amount_minor" :signed="true"/></td>
</tr>
@empty
<tr><td colspan="6"><div class="empty"><h2>No transactions match</h2><p>Try a different search or <a href="{{ route('transactions.index',$biz) }}">clear the filters</a>.</p></div></td></tr>
@endforelse
</tbody></table></div>
<div class="pager">{{ $rows->links('partials.pager') }}</div>
@if($cur->can('transactions.cash'))
<dialog id="dlg-cash"><form method="post" action="{{ route('transactions.cash',$biz) }}" data-validate>@csrf
 <div class="dh"><h2>Add cash entry</h2><button type="button" class="icon-btn" data-close-dialog aria-label="Close"><x-icon name="x"/></button></div>
 <div class="db">
  <div class="field"><label for="ce-a">Account</label><select id="ce-a" name="account_id">@foreach($accounts as $a)<option value="{{ $a->id }}" @selected($a->kind==='cash')>{{ $a->name }}</option>@endforeach</select></div>
  <div class="grid g2" style="gap:12px"><div class="field"><label for="ce-d">Date</label><input id="ce-d" type="date" name="date" value="{{ now()->toDateString() }}" required></div><div class="field"><label for="ce-dir">Money</label><select id="ce-dir" name="direction"><option value="in">In (received)</option><option value="out">Out (paid)</option></select></div></div>
  <div class="field"><label for="ce-amt">Amount</label><input id="ce-amt" name="amount" inputmode="decimal" autocomplete="off" pattern="[0-9][0-9,]*(\.[0-9]{1,2})?" title="Numbers only, for example 1250 or 1,250.50" required placeholder="0.00"></div>
  <div class="field"><label for="ce-desc">Description</label><input id="ce-desc" name="description" required maxlength="200"></div>
  <div class="field"><label for="ce-cat">Category</label><select id="ce-cat" name="category_id"><option value="">Decide later</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
 </div>
 <div class="df"><button type="button" class="btn" data-close-dialog>Cancel</button><button class="btn primary">Save entry</button></div></form></dialog>
@endif
@endsection
