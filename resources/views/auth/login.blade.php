@extends('layouts.app')
@section('title','Sign in')
@section('content')
<div class="auth">
 <div class="art"><img src="{{ asset('logo.svg') }}" alt="BizLedger" width="64" height="64"><h1>Know where your money is.</h1><div class="ruled"><p>Bring in your bank, M-Pesa and cash records. Match them to invoices and receipts. See your cash position and what customers owe, with every figure traceable to a record.</p></div><p class="small">BizLedger is not a bank, lender or payment processor.</p></div>
 <div class="form">
  <h1 class="dbl" style="margin-bottom:16px">Sign in</h1>
  @include('partials.flash')
  <form method="post" action="{{ url('/login') }}" data-validate>@csrf
   <div class="field @error('email') invalid @enderror"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" autofocus></div>
   <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
   <button class="btn primary" style="width:100%">Sign in</button>
  </form>
  <p style="margin-top:16px">New here? <a href="{{ route('register') }}">Create an account</a></p>
 </div>
</div>
@endsection
