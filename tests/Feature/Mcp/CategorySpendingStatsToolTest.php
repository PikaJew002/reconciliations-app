<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\SpendingServer;
use App\Mcp\Tools\GetCategorySpendingStats;
use App\Models\Account;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\Order;
use App\Models\OrderComponent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CategorySpendingStatsToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_category_totals_for_an_inclusive_date_range(): void
    {
        $user = User::factory()->create();
        $groceries = Category::factory()->for($user)->expense()->create(['name' => 'Groceries']);
        $dining = Category::factory()->for($user)->expense()->create(['name' => 'Dining']);
        $rent = Category::factory()->for($user)->bill()->create(['name' => 'Rent']);

        $this->spend($user, $groceries, -60.0, '2026-11-01');
        $this->spend($user, $groceries, -40.0, '2026-11-30');
        $this->spend($user, $groceries, -500.0, '2026-12-01');
        $this->spend($user, $dining, -50.0, '2026-11-15');
        $this->spend($user, null, -10.0, '2026-11-20');
        $this->spend($user, $rent, -1000.0, '2026-11-03', BankTransaction::CLASSIFICATION_BILL);

        $order = Order::factory()->create([
            'user_id' => $user->id,
            'import_batch_id' => ImportBatch::factory()->create(['user_id' => $user->id])->id,
            'ordered_at' => '2026-11-10',
        ]);
        OrderComponent::factory()->create([
            'order_id' => $order->id,
            'order_item_id' => null,
            'type' => 'product',
            'amount' => 25.0,
            'category_id' => $dining->id,
        ]);

        SpendingServer::actingAs($user)
            ->tool(GetCategorySpendingStats::class, [
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
            ])
            ->assertOk()
            ->assertStructuredContentPath('period.days', 30)
            ->assertStructuredContentPath('total_spend', 1185)
            ->assertStructuredContentPath('total_income', null)
            ->assertStructuredContentPath('sections.expense.total', 185)
            ->assertStructuredContentPath('sections.expense.categories.0.name', 'Groceries')
            ->assertStructuredContentPath('sections.expense.categories.0.amount', 100)
            ->assertStructuredContentPath('sections.expense.categories.1.name', 'Dining')
            ->assertStructuredContentPath('sections.expense.categories.1.amount', 75)
            ->assertStructuredContentPath('sections.expense.uncategorized.amount', 10)
            ->assertStructuredContentPath('sections.bill.total', 1000)
            ->assertStructuredContentPath('sections.bill.categories.0.percent_of_total', 100)
            ->assertStructuredContentMissingPath('sections.income');
    }

    public function test_it_only_reports_the_authenticated_users_spend(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $theirs = Category::factory()->for($other)->expense()->create();
        $this->spend($other, $theirs, -80.0, '2026-11-05');

        SpendingServer::actingAs($user)
            ->tool(GetCategorySpendingStats::class, [
                'start_date' => '2026-11-01',
                'end_date' => '2026-11-30',
                'kinds' => ['expense'],
            ])
            ->assertOk()
            ->assertStructuredContentPath('total_spend', 0)
            ->assertStructuredContentPath('sections.expense.categories', []);
    }

    public function test_it_rejects_an_end_date_before_the_start_date(): void
    {
        SpendingServer::actingAs(User::factory()->create())
            ->tool(GetCategorySpendingStats::class, [
                'start_date' => '2026-11-30',
                'end_date' => '2026-11-01',
            ])
            ->assertHasErrors(['end_date must be on or after start_date.']);
    }

    public function test_http_endpoint_requires_oauth_and_points_clients_at_discovery(): void
    {
        $this->postJson(route('mcp.spending'), $this->toolCallPayload())
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp/spending').'"');

        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('authorization_endpoint', route('passport.authorizations.authorize'))
            ->assertJsonPath('registration_endpoint', route('mcp.oauth.register'));
    }

    public function test_sanctum_api_tokens_are_not_accepted(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Leftover', ['leftover:read'])->plainTextToken;

        $this->withToken($token)
            ->postJson(route('mcp.spending'), $this->toolCallPayload())
            ->assertUnauthorized();
    }

    public function test_redirect_uris_outside_allowed_domains_are_rejected(): void
    {
        $this->postJson(route('mcp.oauth.register'), [
            'client_name' => 'Evil',
            'redirect_uris' => ['https://evil.example/callback'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
    }

    public function test_full_oauth_flow_grants_access_to_the_signed_in_users_stats(): void
    {
        $this->usePassportTestKeys();

        $user = User::factory()->create();
        $groceries = Category::factory()->for($user)->expense()->create(['name' => 'Groceries']);
        $this->spend($user, $groceries, -42.5, '2026-11-12');

        $redirectUri = 'https://claude.ai/api/mcp/auth_callback';
        $clientId = $this->postJson(route('mcp.oauth.register'), [
            'client_name' => 'Claude',
            'redirect_uris' => [$redirectUri],
        ])->assertCreated()->json('client_id');

        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'mcp:use',
            'state' => 'abc',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        $this->get('/oauth/authorize?'.$query)->assertRedirect('/login');

        $consent = $this->actingAs($user)->get('/oauth/authorize?'.$query)->assertOk();
        $authToken = session('authToken');
        $this->assertNotNull($authToken);
        $consent->assertSee('Claude');

        $approved = $this->actingAs($user)->post('/oauth/authorize', [
            'state' => 'abc',
            'client_id' => $clientId,
            'auth_token' => $authToken,
        ]);
        parse_str((string) parse_url($approved->headers->get('Location'), PHP_URL_QUERY), $callback);
        $this->assertSame('abc', $callback['state']);

        $accessToken = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'code' => $callback['code'],
            'code_verifier' => $verifier,
        ])->assertOk()->json('access_token');

        app('auth')->forgetGuards();
        $this->flushSession();

        $this->withToken($accessToken)
            ->postJson(route('mcp.spending'), $this->toolCallPayload())
            ->assertOk()
            ->assertJsonPath('result.structuredContent.total_spend', 42.5)
            ->assertJsonPath('result.structuredContent.sections.expense.categories.0.name', 'Groceries');
    }

    /**
     * @return array<string, mixed>
     */
    private function toolCallPayload(): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_category_spending_stats',
                'arguments' => ['start_date' => '2026-11-01', 'end_date' => '2026-11-30'],
            ],
        ];
    }

    private function usePassportTestKeys(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);

        config([
            'passport.private_key' => $private,
            'passport.public_key' => openssl_pkey_get_details($key)['key'],
        ]);
    }

    private function spend(
        User $user,
        ?Category $category,
        float $amount,
        string $postedAt,
        string $classification = BankTransaction::CLASSIFICATION_EXPENSE,
    ): void {
        BankTransaction::factory()->create([
            'user_id' => $user->id,
            'account_id' => Account::factory()->create()->id,
            'import_batch_id' => ImportBatch::factory()->create(['user_id' => $user->id])->id,
            'amount' => $amount,
            'classification' => $classification,
            'category_id' => $category?->id,
            'posted_at' => $postedAt,
        ]);
    }
}
