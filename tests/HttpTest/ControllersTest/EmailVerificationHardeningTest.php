<?php

namespace Tests;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;

class EmailVerificationHardeningTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // The signature guard in AuthController::verify() sits behind this
        // option; the default is false, which would render a 200 notice page.
        option(['require_verification' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // R6: a signed link expires after one hour
    public function testSignedLinkExpiresAfterOneHour()
    {
        $user = User::factory()->create(['verified' => false]);
        $url = URL::temporarySignedRoute(
            'auth.verify', Carbon::now()->addHour(),
            ['user' => $user, 'hash' => hash('sha256', $user->email)], false
        );

        Carbon::setTestNow(Carbon::now()->addHours(2));
        $this->get($url)->assertForbidden();
    }

    // R7: tampering with the hash segment invalidates the link
    public function testTamperedHashIsForbidden()
    {
        $user = User::factory()->create(['verified' => false]);
        $url = URL::temporarySignedRoute(
            'auth.verify', Carbon::now()->addHour(),
            ['user' => $user, 'hash' => hash('sha256', $user->email)], false
        );

        $tampered = preg_replace('/(.{5})$/', 'xxxxx', $url);
        $this->assertNotSame($url, $tampered);
        $this->get($tampered)->assertForbidden();
    }

    // R8: changing the email invalidates an already-issued link
    public function testChangedEmailInvalidatesOldLink()
    {
        $user = User::factory()->create(['verified' => false]);
        $url = URL::temporarySignedRoute(
            'auth.verify', Carbon::now()->addHour(),
            ['user' => $user, 'hash' => hash('sha256', $user->email)], false
        );

        $user->email = 'changed@example.com';
        $user->save();

        $this->get($url)->assertForbidden();
    }
}
