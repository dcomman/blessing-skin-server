<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

/**
 * In-app OAuth client management.
 *
 * Passport 13 no longer ships the `/oauth/clients` endpoints that the
 * `/user/oauth/manage` page has always talked to, so the four routes are
 * implemented here on top of Passport's own repository. That repository
 * already knows how to talk to both the legacy (integer ID, `redirect`,
 * `user_id`) and the current (UUID ID, `redirect_uris`, `owner_*`) schema,
 * which keeps 6.0.x upgrades and fresh installs on the same code path.
 */
class OAuthClientController extends Controller
{
    protected ClientRepository $clients;

    public function __construct(ClientRepository $clients)
    {
        $this->clients = $clients;
    }

    /**
     * List the OAuth clients owned by the current user.
     */
    public function index(Request $request): JsonResponse
    {
        $apps = $this->clients->forUser($request->user())
            ->map(fn (Client $client) => $this->present($client))
            ->values();

        return response()->json($apps);
    }

    /**
     * Register a new authorization code client for the current user.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validateClient($request);

        $client = $this->clients->createAuthorizationCodeGrantClient(
            $data['name'],
            [$data['redirect']],
            true,
            $request->user(),
        );

        // The plain secret is only available on the instance that created it.
        return response()->json($this->present($client, withSecret: true), 201);
    }

    /**
     * Update the name and callback URL of one of the current user's clients.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $client = $this->findOwned($request, $id);
        $data = $this->validateClient($request);

        $this->clients->update($client, $data['name'], [$data['redirect']]);

        return response()->json($this->present($client->fresh()));
    }

    /**
     * Revoke one of the current user's clients.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $client = $this->findOwned($request, $id);

        $this->clients->delete($client);

        return response()->json(['code' => 0]);
    }

    /**
     * Resolve a client that belongs to the current user, or abort with 404.
     */
    protected function findOwned(Request $request, string $id): Client
    {
        $client = $this->clients->findForUser($id, $request->user());

        abort_if($client === null, 404, trans('errors.http.msg-404'));

        return $client;
    }

    /**
     * Validate the payload shared by create and update.
     */
    protected function validateClient(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'redirect' => ['required', 'string', 'max:2048', 'url', 'starts_with:http://,https://'],
        ]);
    }

    /**
     * Shape a client for the single-callback UI used by the manage page.
     */
    protected function present(Client $client, bool $withSecret = false): array
    {
        return [
            'id' => $client->getKey(),
            'name' => $client->name,
            'secret' => $withSecret ? $client->plainSecret : null,
            'redirect' => $client->redirect_uris[0] ?? '',
        ];
    }
}
