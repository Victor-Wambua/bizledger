<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title', 'BizLedger') · BizLedger</title>
<meta name="color-scheme" content="light dark">
<link rel="icon" type="image/svg+xml" href="{{ asset('logo.svg') }}">
<script src="{{ asset('theme-init.js') }}"></script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
@isset($biz)
  @if($biz->is_demo)<div class="sim" role="region" aria-label="Synthetic data notice">Synthetic demonstration data · No real money, accounts or people</div>@endif
@endisset
@php
 $nav = [['dashboard','Home','home'],['reconcile','Reconcile','recon'],['approvals','Approvals','check'],['categorise','Categorise','tag'],['transactions.index','Transactions','list'],['import','Import','import'],['invoices.index','Invoices','doc'],['expenses.index','Expenses & receipts','receipt'],['reports','Reports','chart'],['assistant','Ask BizLedger','chat'],['settings','Settings & controls','gear']];
 $perm = ['approvals'=>'reconcile.propose','reports'=>'reports.view','assistant'=>'assistant.use','import'=>'import.run','reconcile'=>'transactions.view','categorise'=>'transactions.categorise'];
 $badges = [];
 if(isset($biz)){
   $badges['reconcile'] = \App\Models\Transaction::whereIn('recon_state',['needs_review'])->whereNull('transfer_group')->count();
   $badges['approvals'] = \App\Models\ApprovalRequest::where('status','pending')->count();
   $badges['categorise'] = \App\Models\Transaction::whereNull('category_id')->whereNull('transfer_group')->whereNull('reverses_id')->where('kind','!=','reversal')->count();
 }
 $here = fn($r) => request()->routeIs($r) || request()->routeIs(explode('.',$r)[0].'.*');
@endphp
@isset($biz)
<div class="app">
 <aside class="side" aria-label="Primary">
  <a class="brand" href="{{ route('dashboard',$biz) }}" aria-label="BizLedger home"><img src="{{ asset('logo.svg') }}" alt="" width="34" height="34"><b>BizLedger</b></a>
  <nav class="nav" aria-label="Main">
   @foreach($nav as [$r,$label,$ic])
     @if(!isset($perm[$r]) || $cur->can($perm[$r]))
     <a href="{{ route($r,$biz) }}" @if($here($r)) aria-current="page" @endif><x-icon :name="$ic"/><span>{{ $label }}</span>@if(($badges[$r] ?? 0) > 0)<span class="badge" aria-label="{{ $badges[$r] }} waiting">{{ $badges[$r] }}</span>@endif</a>
     @endif
   @endforeach
  </nav>
  <div style="margin-top:auto" class="small muted"><div class="nav-sec">Trust</div><div style="padding:0 12px 8px"><span class="lock"><x-icon name="lock"/> Closed periods locked · every change audited</span></div></div>
 </aside>
 <div class="main">
  <header class="top">
   <div class="pos-rel"><a class="btn sm" href="{{ route('businesses.index') }}" title="Switch business">{{ $biz->name }} ▾</a></div>
   <form class="search" role="search" action="{{ route('transactions.index',$biz) }}"><x-icon name="search"/><label class="sr" for="gs">Search transactions</label><input id="gs" type="search" name="q" placeholder="Search transactions…" autocomplete="off"></form>
   <span class="grow"></span>
   <span class="chip neutral" title="Your role in this business">{{ ucfirst($role) }}</span>
   <button class="icon-btn" type="button" data-theme-toggle aria-label="Toggle dark mode"><x-icon name="moon"/></button>
   <form method="post" action="{{ route('logout') }}">@csrf<button class="btn sm ghost">Sign out</button></form>
  </header>
  <header class="mtop">
   <a class="brand" href="{{ route('dashboard',$biz) }}" style="padding:0" aria-label="BizLedger home"><img src="{{ asset('logo.svg') }}" alt="" width="30" height="30"></a>
   <a class="biz" href="{{ route('businesses.index') }}" style="text-decoration:none;color:inherit"><b>{{ $biz->name }}</b><span class="xs muted">{{ ucfirst($role) }} · {{ $biz->currency }}</span></a>
   <button class="icon-btn" type="button" data-theme-toggle aria-label="Toggle dark mode"><x-icon name="moon"/></button>
  </header>
  <main id="main" tabindex="-1" class="page">
   @include('partials.flash')
   {{ $slot ?? '' }}
   @yield('content')
  </main>
 </div>
</div>
<nav class="mnav" aria-label="Primary mobile">
 <a href="{{ route('dashboard',$biz) }}" @if($here('dashboard')) aria-current="page" @endif><x-icon name="home"/>Home</a>
 <a href="{{ route('reconcile',$biz) }}" @if($here('reconcile')) aria-current="page" @endif><x-icon name="recon"/>Review @if(($badges['reconcile'] ?? 0) > 0)<span class="badge" aria-label="{{ $badges['reconcile'] }} to review">{{ $badges['reconcile'] }}</span>@endif</a>
 <button class="fab" type="button" data-open-sheet="capture" aria-label="Capture a receipt"><x-icon name="cam"/></button>
 <a href="{{ route('invoices.index',$biz) }}" @if($here('invoices.index')) aria-current="page" @endif><x-icon name="doc"/>Invoices</a>
 <button type="button" data-open-sheet="more"><x-icon name="more"/>More</button>
</nav>
@if($cur->can('expenses.manage'))
<div class="scrim hide" data-scrim></div>
<section class="sheet hide" id="sheet-capture" role="dialog" aria-modal="true" aria-label="Capture a receipt">
 <div class="grab"></div>
 <h2 class="dbl" style="margin-bottom:12px">Capture a receipt</h2>
 <form method="post" action="{{ route('expenses.store',$biz) }}" enctype="multipart/form-data" data-validate>
  @csrf
  <div class="field"><label for="c-receipt">Photo or PDF of the receipt</label><input id="c-receipt" type="file" name="receipt" accept="image/jpeg,image/png,application/pdf" capture="environment"><span class="hint">JPEG, PNG or PDF, up to 5 MB. Stored privately.</span></div>
  <div class="field"><label for="c-vendor">Vendor</label><input id="c-vendor" name="vendor" required autocomplete="off"></div>
  <div class="g2 grid" style="gap:12px"><div class="field"><label for="c-date">Date</label><input id="c-date" type="date" name="expense_date" value="{{ now()->toDateString() }}" required></div>
  <div class="field"><label for="c-amt">Amount ({{ $biz->currency }})</label><input id="c-amt" name="amount" inputmode="decimal" autocomplete="off" pattern="[0-9][0-9,]*(\.[0-9]{1,2})?" title="Numbers only, for example 1250 or 1,250.50" required placeholder="0.00"></div></div>
  <div class="field"><label for="c-cat">Category</label><select id="c-cat" name="category_id" required>@foreach(\App\Models\Category::where('kind','expense')->orderBy('name')->get() as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
  <div class="row"><button class="btn primary" style="flex:1">Save expense</button><button class="btn" type="button" data-close-sheet>Cancel</button></div>
 </form>
</section>
@endif
<section class="sheet hide" id="sheet-more" role="dialog" aria-modal="true" aria-label="More">
 <div class="grab"></div>
 <nav class="nav" aria-label="More pages">
  @foreach($nav as [$r,$label,$ic])
   @if(!in_array($r,['dashboard','reconcile','invoices.index']) && (!isset($perm[$r]) || $cur->can($perm[$r])))<a href="{{ route($r,$biz) }}"><x-icon :name="$ic"/><span>{{ $label }}</span></a>@endif
  @endforeach
  <a href="{{ route('recurring',$biz) }}"><x-icon name="repeat"/><span>Recurring payments</span></a>
  <a href="{{ route('businesses.index') }}"><x-icon name="swap"/><span>Switch business</span></a>
  <form method="post" action="{{ route('logout') }}">@csrf<button class="btn ghost" style="width:100%;justify-content:flex-start">Sign out</button></form>
 </nav>
</section>
@else
 <main id="main" tabindex="-1">@include('partials.flash')@yield('content')</main>
@endisset
<div id="toasts" role="status" aria-live="polite"></div>
</body>
</html>
