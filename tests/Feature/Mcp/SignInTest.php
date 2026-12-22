<?php

namespace Tests\Feature\Mcp;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
    }

    public function test_client_signs_in_and_calls_a_tool(): void
    {
        $user = User::factory()->create(['email' => 'mato@example.com', 'password' => 'secret-pass']);

        $tokens = $this->connect($user)->assertOk()->json();

        $this->app['auth']->forgetGuards();
        $this->callMcp($tokens['access_token'])->assertOk()
            ->assertJsonCount(4, 'result.tools')
            ->assertJsonPath('result.tools.0.annotations.readOnlyHint', true);

        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $this->clientId,
        ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);
    }

    public function test_calls_without_a_valid_mcp_token_get_401_with_discovery(): void
    {
        $metadata = $this->callMcp(null)->assertUnauthorized()->headers->get('WWW-Authenticate');
        $this->assertStringContainsString('/.well-known/oauth-protected-resource/mcp', $metadata);
        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJsonPath('resource', url('/mcp'));

        // no Accept header: still 401, never a redirect to the login page
        $this->post('/mcp')->assertUnauthorized();

        $jwt = auth('api')->login(User::factory()->create());
        $this->callMcp($jwt)->assertUnauthorized();
    }

    public function test_mcp_token_does_not_open_the_admin_api(): void
    {
        $user = User::factory()->create(['email' => 'mato@example.com', 'password' => 'secret-pass']);
        $token = $this->connect($user)->json('access_token');

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/admin/lessons')->assertUnauthorized();
    }

    public function test_only_known_redirect_hosts_can_register(): void
    {
        $this->postJson('/oauth/register', ['client_name' => 'x', 'redirect_uris' => ['https://evil.example/cb']])
            ->assertStatus(400);
        $this->postJson('/oauth/register', ['client_name' => 'x', 'redirect_uris' => ['http://localhost:3118/callback']])
            ->assertCreated();
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['email' => 'mato@example.com']);
        $this->from('/login')->post('/login', ['email' => 'mato@example.com', 'password' => 'bad'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    private string $clientId;

    private function connect(User $user): TestResponse
    {
        $this->clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::CALLBACK]])
            ->assertCreated()->json('client_id');

        $verifier = Str::random(64);
        // alphabetical, because Laravel sorts the query of the URL it returns to after login
        $authorize = '/oauth/authorize?'.http_build_query([
            'client_id' => $this->clientId,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'redirect_uri' => self::CALLBACK,
            'response_type' => 'code',
            'scope' => 'mcp:use',
            'state' => 'abc',
        ]);

        $this->get($authorize)->assertRedirect('/login');
        $this->get('/login')->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass'])->assertRedirect($authorize);
        $this->get($authorize)->assertOk()->assertSee('Claude')->assertSee('claude.ai');

        $location = $this->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK, $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('abc', $query['state']);

        return $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $this->clientId, 'redirect_uri' => self::CALLBACK,
            'code' => $query['code'], 'code_verifier' => $verifier,
        ]);
    }

    private function callMcp(?string $token): TestResponse
    {
        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => (object) []], array_filter([
            'Authorization' => $token ? 'Bearer '.$token : null,
        ]));
    }
}
