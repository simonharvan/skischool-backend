<x-mcp-page title="Prihlásenie">
    <p>Lyžiarska škola Skimedved</p>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label>E-mail
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </label>
        <label>Heslo
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        @if ($errors->any())
            <p class="error" role="alert">{{ $errors->first() }}</p>
        @endif
        <button type="submit" class="primary">Prihlásiť sa</button>
    </form>
</x-mcp-page>
