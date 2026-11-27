@extends('layouts.app')
@section('title','Create account')
@section('content')
<div class="auth-wrap">
 <h1 class="dbl" style="margin-bottom:16px">Create your account</h1>
 @include('partials.flash')
 <form method="post" action="{{ url('/register') }}" data-validate>@csrf
  <div class="field"><label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" required autocomplete="name"></div>
  <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></div>
  <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required minlength="10" autocomplete="new-password"><span class="hint">At least 10 characters with letters and numbers.</span></div>
  <div class="field"><label for="pc">Repeat password</label><input id="pc" type="password" name="password_confirmation" required autocomplete="new-password"></div>
  <button class="btn primary" style="width:100%">Create account</button>
 </form>
 <p style="margin-top:16px">Already registered? <a href="{{ route('login') }}">Sign in</a></p>
</div>
@endsection
