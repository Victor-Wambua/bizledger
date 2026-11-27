@extends('layouts.app')
@section('title','Set up your business')
@section('content')
<div class="auth-wrap" style="max-width:680px">
 <h1 class="dbl" style="margin-bottom:8px">Set up your business</h1>
 <p class="muted">Three quick things: the business, where its money lives, then your first import.</p>
 @include('partials.flash')
 <form method="post" action="{{ route('businesses.store') }}" data-validate class="card">@csrf
  <h2>1. The business</h2>
  <div class="field"><label for="name">Business name</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="120"></div>
  <div class="grid g3" style="gap:12px">
   <div class="field"><label for="type">Type</label><select id="type" name="type">@foreach(['retail'=>'Retail / shop','services'=>'Services','trades'=>'Trades & contracting','food'=>'Food & hospitality','farming'=>'Farming','other'=>'Other'] as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
   <div class="field"><label for="currency">Currency</label><select id="currency" name="currency">@foreach($currencies as $c)<option>{{ $c }}</option>@endforeach</select></div>
   <div class="field"><label for="fy">Financial year starts</label><select id="fy" name="fy_start_month">@foreach(range(1,12) as $m)<option value="{{ $m }}">{{ date('F', mktime(0,0,0,$m,1)) }}</option>@endforeach</select></div>
  </div>
  <h2 style="margin-top:16px">2. Accounts</h2>
  <p class="small muted">Add the bank accounts, mobile-money till and cash drawer you want to track. Opening balance is what was in it before your first imported transaction.</p>
  @foreach([['Main bank account','bank'],['Mobile money till','mobile_money'],['Cash drawer','cash']] as $i=>[$n,$k])
  <div class="grid g3" style="gap:12px">
   <div class="field"><label for="a{{ $i }}n">Account {{ $i+1 }} name</label><input id="a{{ $i }}n" name="accounts[{{ $i }}][name]" value="{{ $i==0 ? old('accounts.0.name',$n) : old("accounts.$i.name") }}" @if($i==0) required @endif maxlength="80"></div>
   <div class="field"><label for="a{{ $i }}k">Kind</label><select id="a{{ $i }}k" name="accounts[{{ $i }}][kind]">@foreach(['bank'=>'Bank','mobile_money'=>'Mobile money','cash'=>'Cash'] as $kk=>$v)<option value="{{ $kk }}" @selected($kk==$k)>{{ $v }}</option>@endforeach</select></div>
   <div class="field"><label for="a{{ $i }}o">Opening balance</label><input id="a{{ $i }}o" name="accounts[{{ $i }}][opening]" inputmode="decimal" value="{{ old("accounts.$i.opening",'0') }}"></div>
  </div>
  @endforeach
  <button class="btn primary">Create business</button>
 </form>
</div>
@endsection
