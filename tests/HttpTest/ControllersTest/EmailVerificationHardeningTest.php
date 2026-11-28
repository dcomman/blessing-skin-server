<?php

namespace Tests;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\URL;

class EmailVerificationHardeningTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        // Restore the default so this class never leaks state into
        // AuthControllerTest::testVerify (which asserts the disabled branch).
        option(['require_verification' => 'false']);
        parent::tearDown();
    }

    // R6: a signed link expires after one hour
    public function testSignedLinkExpiresAfterOneHour()
    {
        option(['require_verification' => true]);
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
        option(['require_verification' => true]);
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
        option(['require_verification' => true]);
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
