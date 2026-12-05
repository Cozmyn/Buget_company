<x-auth-layout title="Recuperare parolă">
    <h1>Recuperează parola</h1><p>Introdu adresa contului pentru a primi un link de resetare, valabil 60 de minute.</p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    <form method="POST" action="{{ route('password.email') }}">@csrf
        <label>Adresă de e-mail<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email">@error('email')<span class="error" role="alert">{{ $message }}</span>@enderror</label>
        <button class="primary-button">Trimite linkul de resetare</button>
    </form>
    <p><a href="{{ route('login') }}">Înapoi la conectare</a></p>
</x-auth-layout>
