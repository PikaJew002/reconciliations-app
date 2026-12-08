<?php

namespace Tests\Feature\ApiTokens;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Tests\TestCase;

class ConnectedAppsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected(): void
    {
        $this->get(route('api-tokens.connected-apps'))->assertRedirect('/login');
    }

    public function test_it_lists_only_the_users_live_connections(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $claude = $this->client('Claude');
        $old = $this->client('Old app');
        $refreshable = $this->client('Refreshable');

        $this->token($user, $claude);
        $this->token($other, $claude);
        $this->token($user, $old, expiresAt: now()->subDay());
        $this->token($user, $old, revoked: true);
        $this->token($user, $refreshable, expiresAt: now()->subDay(), refreshExpiresAt: now()->addDays(10));

        $this->actingAs($user)
            ->get(route('api-tokens.connected-apps'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ApiTokens/ConnectedApps')
                ->has('apps', 2)
                ->where('apps', fn ($apps) => collect($apps)->pluck('name')->sort()->values()->all() === ['Claude', 'Refreshable'])
                ->where('endpoint', route('mcp.spending')));
    }

    public function test_disconnect_revokes_access_and_refresh_tokens(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $claude = $this->client('Claude');

        $mine = $this->token($user, $claude, refreshExpiresAt: now()->addDays(10));
        $theirs = $this->token($other, $claude);

        $this->actingAs($user)
            ->delete(route('api-tokens.connected-apps.destroy', $claude->id))
            ->assertRedirect(route('api-tokens.connected-apps'))
            ->assertSessionHas('success');

        $this->assertTrue($mine->fresh()->revoked);
        $this->assertTrue(RefreshToken::where('access_token_id', $mine->id)->first()->revoked);
        $this->assertFalse($theirs->fresh()->revoked);
    }

    public function test_cannot_disconnect_an_app_the_user_has_not_connected(): void
    {
        $user = User::factory()->create();
        $claude = $this->client('Claude');
        $this->token(User::factory()->create(), $claude);

        $this->actingAs($user)
            ->delete(route('api-tokens.connected-apps.destroy', $claude->id))
            ->assertNotFound();
    }

    private function client(string $name): Client
    {
        return app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            $name,
            ['https://claude.ai/api/mcp/auth_callback'],
            confidential: false,
        );
    }

    private function token(
        User $user,
        Client $client,
        bool $revoked = false,
        $expiresAt = null,
        $refreshExpiresAt = null,
    ): Token {
        $token = Token::forceCreate([
            'id' => Str::random(80),
            'user_id' => $user->id,
            'client_id' => $client->id,
            'scopes' => ['mcp:use'],
            'revoked' => $revoked,
            'expires_at' => $expiresAt ?? now()->addHour(),
        ]);

        if ($refreshExpiresAt !== null) {
            RefreshToken::forceCreate([
                'id' => Str::random(80),
                'access_token_id' => $token->id,
                'revoked' => false,
                'expires_at' => $refreshExpiresAt,
            ]);
        }

        return $token;
    }
}
