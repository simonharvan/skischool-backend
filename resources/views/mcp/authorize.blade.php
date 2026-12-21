@php($redirectUri = $request->query('redirect_uri', $client->redirect_uris[0] ?? ''))
<x-mcp-page title="Povoliť prístup?">
    <p><strong>{{ $client->name }}</strong> žiada o prístup na čítanie údajov v rezervačnom systéme lyžiarskej školy vrátane kontaktov a platieb.</p>
    <p>Prihlásený účet: {{ $user->email }}</p>
    <p>Po potvrdení budete presmerovaní na <span class="host">{{ parse_url($redirectUri, PHP_URL_HOST) }}</span>.
        Pokračujte, len ak ste pripojenie sami začali.</p>
    <form method="POST" action="{{ route('passport.authorizations.approve') }}">
        @csrf
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <button type="submit" class="primary">Povoliť</button>
    </form>
    <form method="POST" action="{{ route('passport.authorizations.deny') }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <button type="submit">Zrušiť</button>
    </form>
</x-mcp-page>
