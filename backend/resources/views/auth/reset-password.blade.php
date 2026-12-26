{{-- Page pour écrire un nouveau mot de passe. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" translate="no" class="notranslate"><head><meta charset="utf-8"><x-no-browser-translation /><x-app-icon /><meta name="viewport" content="width=device-width,initial-scale=1"><title>Nouveau mot de passe · PharmaCare</title>@include('components.auth-styles')@include('components.assets')
</head>
<body class="auth-page"><main class="auth-card" aria-labelledby="reset-title">
 <header class="auth-brand"><img class="auth-logo" src="{{ asset('images/pharmacare-logo.png') }}" alt="Logo PharmaCare"><h1 id="reset-title" class="auth-wordmark"><span>Pharma</span><strong>Care</strong></h1><p>Choisissez un nouveau mot de passe sécurisé.</p></header>
 @if($errors->any())<div class="auth-alert auth-alert--error" role="alert"><span class="material-symbols-outlined">error</span><span>{{ $errors->first() }}</span></div>@endif
 <form class="auth-form" method="post" action="{{ route('password.update') }}">@csrf<input type="hidden" name="token" value="{{ $token }}">
  <x-app-input name="email" label="Adresse e-mail" type="email" icon="mail" :value="old('email',$email)" required autocomplete="email" />
  @foreach([['password','Nouveau mot de passe','new-password'],['password_confirmation','Confirmer le mot de passe','new-password']] as [$name,$label,$autocomplete])
   <label class="app-field {{ $errors->has($name) ? 'is-error' : '' }}" for="{{ $name }}"><span class="app-field__label">{{ $label }} <span class="app-field__required">*</span></span><span class="app-field__control app-field__control--icon auth-password-control"><span class="material-symbols-outlined">lock</span><input class="app-field__input" id="{{ $name }}" name="{{ $name }}" type="password" minlength="6" required autocomplete="{{ $autocomplete }}"><button class="auth-password-toggle" type="button" data-password-toggle="{{ $name }}" aria-label="Afficher le mot de passe"><span class="material-symbols-outlined">visibility</span></button></span></label>
  @endforeach
  <x-app-button type="submit" icon="restart_alt" expanded>Réinitialiser le mot de passe</x-app-button>
  <x-app-button variant="text" :href="route('login')" icon="arrow_back" expanded>Retour à la connexion</x-app-button>
 </form>
</main><script nonce="{{ Vite::cspNonce() }}">document.querySelectorAll('[data-password-toggle]').forEach(button=>button.addEventListener('click',()=>{const input=document.getElementById(button.dataset.passwordToggle);const visible=input.type==='text';input.type=visible?'password':'text';button.querySelector('span').textContent=visible?'visibility':'visibility_off';button.setAttribute('aria-label',visible?'Afficher le mot de passe':'Masquer le mot de passe');input.focus()}));</script></body></html>
