@extends('layouts.app')
@section('title','Two-step sign-in')
@section('content')
<div class="auth-wrap">
 <h1 class="dbl" style="margin-bottom:12px">Two-step sign-in</h1>
 <p class="muted">Enter the 6-digit code from your authenticator app, or one of your recovery codes.</p>
 @include('partials.flash')
 @if($locked)<div class="banner bad" role="alert"><div>Too many wrong codes. Please wait before trying again.</div></div>@endif
 <form method="post" action="{{ route('mfa.verify') }}" data-validate>@csrf
  <div class="field"><label for="code">Code</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus maxlength="32"></div>
  <button class="btn primary" style="width:100%">Verify</button>
 </form>
 <form method="post" action="{{ route('logout') }}" style="margin-top:12px">@csrf<button class="btn ghost">Cancel and sign out</button></form>
</div>
@endsection
