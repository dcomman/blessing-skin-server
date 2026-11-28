<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

class OAuthClientControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function createClientFor(User $user, string $name = 'App'): Client
    {
        return app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            $name,
            ['https://app.test/callback'],
            true,
            $user,
        );
    }

    public function testIndexListsOnlyOwnClients()
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $mine = $this->createClientFor($user, 'Mine');
        $this->createClientFor($other, 'Other');

        $this->actingAs($user)
            ->getJson('/oauth/clients')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $mine->getKey())
            ->assertJsonPath('0.name', 'Mine')
            ->assertJsonPath('0.redirect', 'https://app.test/callback')
            ->assertJsonPath('0.secret', null);
    }

    public function testStoreCreatesClient()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/oauth/clients', [
            'name' => 'New App',
            'redirect' => 'https://new.test/callback',
        ]);

        $response->assertCreated()
            ->assertJsonPath('name', 'New App')
            ->assertJsonPath('redirect', 'https://new.test/callback');

        $this->assertNotEmpty($response->json('secret'), 'plain secret should be returned once');

        $client = app(ClientRepository::class)->find($response->json('id'));
        $this->assertNotNull($client);
        $this->assertSame(['https://new.test/callback'], $client->redirect_uris);
        $this->assertTrue($client->hasGrantType('authorization_code'));
        $this->assertTrue($user->oauthApps()->whereKey($client->getKey())->exists());
    }

    public function testUpdateChangesNameAndRedirect()
    {
        $user = User::factory()->create();
        $client = $this->createClientFor($user);

        $this->actingAs($user)
            ->putJson("/oauth/clients/{$client->getKey()}", [
                'name' => 'Renamed',
                'redirect' => 'https://renamed.test/cb',
            ])
            ->assertOk()
            ->assertJsonPath('id', $client->getKey())
            ->assertJsonPath('name', 'Renamed')
            ->assertJsonPath('redirect', 'https://renamed.test/cb');

        $client->refresh();
        $this->assertSame('Renamed', $client->name);
        $this->assertSame(['https://renamed.test/cb'], $client->redirect_uris);
    }

    public function testDestroyRevokesClient()
    {
        $user = User::factory()->create();
        $client = $this->createClientFor($user);

        $this->actingAs($user)
            ->deleteJson("/oauth/clients/{$client->getKey()}")
            ->assertOk();

        $this->assertTrue(app(ClientRepository::class)->findActive($client->getKey()) === null);
        $this->assertSame(1, (int) DB::table('oauth_clients')->where('id', $client->getKey())->value('revoked'));
        $this->actingAs($user)->getJson('/oauth/clients')->assertJsonCount(0);
    }

    public function testCannotTouchAnotherUsersClient()
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $client = $this->createClientFor($owner);

        $this->actingAs($intruder)
            ->putJson("/oauth/clients/{$client->getKey()}", [
                'name' => 'Hijacked',
                'redirect' => 'https://evil.test/cb',
            ])
            ->assertNotFound();

        $this->actingAs($intruder)
            ->deleteJson("/oauth/clients/{$client->getKey()}")
            ->assertNotFound();

        $this->assertSame('App', $client->fresh()->name);
        $this->assertSame(0, (int) DB::table('oauth_clients')->where('id', $client->getKey())->value('revoked'));
    }

    public function testRejectsNonHttpRedirect()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/oauth/clients', [
                'name' => 'Bad',
                'redirect' => 'javascript:alert(1)',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('redirect');
    }

    public function testRequiresVerifiedEmail()
    {
        option(['require_verification' => true]);

        $user = User::factory()->create(['verified' => false]);

        $this->actingAs($user)->getJson('/oauth/clients')->assertForbidden();

        $user->verified = true;
        $user->save();

        $this->actingAs($user)->getJson('/oauth/clients')->assertOk();
    }
}
