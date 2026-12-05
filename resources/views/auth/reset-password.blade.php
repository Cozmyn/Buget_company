<x-auth-layout title="Resetare parolă">
    <h1>Alege o parolă nouă</h1><p>Folosește cel puțin 12 caractere.</p>
    <form method="POST" action="{{ route('password.update') }}">@csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <label>Adresă de e-mail<input type="email" name="email" value="{{ old('email',$request->email) }}" required autocomplete="email">@error('email')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
        <label>Parolă nouă<input type="password" name="password" required minlength="12" autocomplete="new-password">@error('password')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
        <label>Confirmă parola<input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password"></label>
        <button class="primary-button">Resetează parola</button>
    </form>
    <p><a href="{{ route('login') }}">Înapoi la conectare</a></p>
</x-auth-layout>
