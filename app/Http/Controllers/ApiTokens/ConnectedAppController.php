<?php

namespace App\Http\Controllers\ApiTokens;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passport\Token;

/**
 * OAuth clients (e.g. Claude via the spending MCP server) the user has approved.
 */
class ConnectedAppController extends Controller
{
    public function index(Request $request): Response
    {
        $apps = $this->liveTokens($request->user()->id)
            ->with('client:id,name')
            ->get()
            ->groupBy('client_id')
            ->map(function (Collection $tokens): array {
                $latest = $tokens->sortByDesc('created_at')->first();

                return [
                    'client_id' => $latest->client_id,
                    'name' => $latest->client?->name ?? 'Unknown app',
                    'connected_at' => $tokens->min('created_at')->toIso8601String(),
                    'last_authorized_at' => $latest->created_at->toIso8601String(),
                ];
            })
            ->sortByDesc('last_authorized_at')
            ->values()
            ->all();

        return Inertia::render('ApiTokens/ConnectedApps', [
            'apps' => $apps,
            'endpoint' => route('mcp.spending'),
        ]);
    }

    public function destroy(Request $request, string $client): RedirectResponse
    {
        $tokens = Token::query()
            ->where('user_id', $request->user()->id)
            ->where('client_id', $client)
            ->where('revoked', false)
            ->with('refreshToken')
            ->get();

        if ($tokens->isEmpty()) {
            abort(404);
        }

        foreach ($tokens as $token) {
            $token->revoke();
            $token->refreshToken?->revoke();
        }

        return redirect()
            ->route('api-tokens.connected-apps')
            ->with('success', 'App disconnected. It will need your approval to connect again.');
    }

    /**
     * Tokens the client can still use, directly or by refreshing.
     *
     * @return Builder<Token>
     */
    private function liveTokens(int $userId): Builder
    {
        return Token::query()
            ->where('user_id', $userId)
            ->where('revoked', false)
            ->where(fn (Builder $query) => $query
                ->where('expires_at', '>', now())
                ->orWhereHas('refreshToken', fn (Builder $refresh) => $refresh
                    ->where('revoked', false)
                    ->where('expires_at', '>', now())));
    }
}
