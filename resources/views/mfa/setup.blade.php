@extends('layouts.app')
@section('title','Set up two-step sign-in')
@section('content')
<div class="auth-wrap" style="max-width:560px">
 <h1 class="dbl" style="margin-bottom:12px">Set up two-step sign-in</h1>
 @if($required)<div class="banner info"><div><b>Required for your role</b>Owners and accountants approve matches, close periods and change records, so they must use a second step.</div></div>@endif
 @include('partials.flash')
 <ol>
  <li>Install an authenticator app (any TOTP app).</li>
  <li>Scan this code, or type the key by hand:
   <div class="card tight" style="display:inline-block;margin:8px 0;background:#fff" data-testid="qr">{!! $qr !!}</div>
   <div class="mono" data-testid="secret">{{ $secret }}</div></li>
  <li>Enter the 6-digit code it shows.</li>
 </ol>
 <form method="post" action="{{ route('mfa.confirm') }}" data-validate>@csrf
  <div class="field"><label for="code">6-digit code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="12"></div>
  <button class="btn primary">Turn on two-step sign-in</button>
 </form>
 <form method="post" action="{{ route('logout') }}" style="margin-top:12px">@csrf<button class="btn ghost">Sign out</button></form>
</div>
@endsection
