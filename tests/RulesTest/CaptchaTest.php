<?php

namespace Tests;

use App\Rules\Captcha;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class CaptchaTest extends TestCase
{
    public function testCharactersCaptcha()
    {
        session(['captcha' => 'abc']);
        $rule = new Captcha();
        $this->assertFalse($rule->passes('captcha', 'abcd'));
        $this->assertEquals(trans('validation.captcha'), $rule->message());
        $this->assertNull(session('captcha'));

        session(['captcha' => 'abc']);
        $rule = new Captcha();
        $this->assertTrue($rule->passes('captcha', 'abc'));
        $this->assertNull(session('captcha'));
    }

    public function testRecaptcha()
    {
        option(['captcha_provider' => 'recaptcha', 'recaptcha_secretkey' => 'secret']);
        Http::fake(Http::response(['success' => true]));

        $rule = new Captcha();
        $this->assertTrue($rule->passes('captcha', 'value'));
        $this->assertEquals(trans('validation.recaptcha'), $rule->message());
        Http::assertSent(function (Request $request) {
            $this->assertEquals(
                ['secret' => 'secret', 'response' => 'value'],
                $request->data()
            );

            return true;
        });
    }

    public function testRecaptchaFailure()
    {
        option(['captcha_provider' => 'recaptcha', 'recaptcha_secretkey' => 'secret']);
        Http::fake(Http::response(['success' => false]));

        $rule = new Captcha();
        $this->assertFalse($rule->passes('captcha', 'value'));
    }

    public function testLegacyRecaptchaWithoutProviderOption()
    {
        // Sites upgraded from old versions only have recaptcha_secretkey
        // configured and no captcha_provider option, they should keep
        // using reCAPTCHA.
        option(['captcha_provider' => 'builtin', 'recaptcha_secretkey' => 'secret']);
        Http::fake(Http::response(['success' => true]));

        $rule = new Captcha();
        $this->assertTrue($rule->passes('captcha', 'value'));
        $this->assertEquals(trans('validation.recaptcha'), $rule->message());

        // Once the secret key is cleared, fall back to the built-in captcha.
        option(['recaptcha_secretkey' => '']);
        $this->assertEquals(trans('validation.captcha'), $rule->message());
    }

    public function testTcaptcha()
    {
        option([
            'captcha_provider' => 'tcaptcha',
            'tcaptcha_app_id' => 'appid',
            'tcaptcha_secret_key' => 'appsecret',
        ]);
        Http::fake(Http::response(['r' => 0, 'err_msg' => 'OK']));

        $rule = new Captcha();
        $this->assertTrue(
            $rule->passes('captcha', json_encode(['ticket' => 't01', 'randstr' => 'r01']))
        );
        $this->assertEquals(trans('validation.tcaptcha'), $rule->message());
        Http::assertSent(function (Request $request) {
            $this->assertEquals('ssl.captcha.qq.com', $request->toPsrRequest()->getUri()->getHost());
            $query = [];
            parse_str($request->toPsrRequest()->getUri()->getQuery(), $query);
            $this->assertEquals('appid', $query['aid']);
            $this->assertEquals('appsecret', $query['AppSecretKey']);
            $this->assertEquals('t01', $query['Ticket']);
            $this->assertEquals('r01', $query['Randstr']);

            return true;
        });
    }

    public function testTcaptchaFailure()
    {
        option([
            'captcha_provider' => 'tcaptcha',
            'tcaptcha_app_id' => 'appid',
            'tcaptcha_secret_key' => 'appsecret',
        ]);
        Http::fake(Http::response(['r' => 1, 'err_msg' => 'invalid ticket']));

        $rule = new Captcha();
        $this->assertFalse(
            $rule->passes('captcha', json_encode(['ticket' => 't01', 'randstr' => 'r01']))
        );
    }

    public function testTcaptchaMalformedPayload()
    {
        option(['captcha_provider' => 'tcaptcha']);
        Http::fake();

        $rule = new Captcha();
        $this->assertFalse($rule->passes('captcha', 'not-json'));
        $this->assertFalse($rule->passes('captcha', json_encode(['foo' => 'bar'])));
        Http::assertNothingSent();
    }

    public function testNecaptcha()
    {
        option([
            'captcha_provider' => 'necaptcha',
            'necaptcha_captcha_id' => 'captcha_id',
            'necaptcha_secret_id' => 'secret_id',
            'necaptcha_secret_key' => 'secret_key',
        ]);
        Http::fake(Http::response(['error' => 0, 'msg' => '', 'result' => true]));

        $rule = new Captcha();
        $this->assertTrue(
            $rule->passes('captcha', json_encode(['validate' => 'v01']))
        );
        $this->assertEquals(trans('validation.necaptcha'), $rule->message());
        Http::assertSent(function (Request $request) {
            $this->assertEquals('c.dun.163.com', $request->toPsrRequest()->getUri()->getHost());
            $data = $request->data();
            $this->assertEquals('captcha_id', $data['captchaId']);
            $this->assertEquals('v01', $data['validate']);
            $this->assertEquals('v2', $data['version']);
            $this->assertEquals('secret_id', $data['secretId']);
            $this->assertArrayHasKey('signature', $data);
            $this->assertArrayHasKey('timestamp', $data);
            $this->assertArrayHasKey('nonce', $data);

            // Signature: parameters sorted by key as "key=value" concatenated,
            // appending secretKey, then MD5.
            ksort($data);
            $toSign = '';
            foreach ($data as $key => $value) {
                if ($key == 'signature') {
                    continue;
                }
                $toSign .= $key.'='.$value;
            }
            $this->assertEquals(md5($toSign.'secret_key'), $data['signature']);

            return true;
        });
    }

    public function testNecaptchaFailure()
    {
        option(['captcha_provider' => 'necaptcha']);
        Http::fake(Http::response(['error' => 0, 'msg' => '', 'result' => false]));

        $rule = new Captcha();
        $this->assertFalse(
            $rule->passes('captcha', json_encode(['validate' => 'v01']))
        );
    }

    public function testTurnstile()
    {
        option([
            'captcha_provider' => 'turnstile',
            'turnstile_secretkey' => 'secret',
        ]);
        Http::fake(Http::response(['success' => true]));

        $rule = new Captcha();
        $this->assertTrue($rule->passes('captcha', 'token'));
        $this->assertEquals(trans('validation.turnstile'), $rule->message());
        Http::assertSent(function (Request $request) {
            $this->assertEquals(
                'challenges.cloudflare.com',
                $request->toPsrRequest()->getUri()->getHost()
            );
            $this->assertEquals(
                ['secret' => 'secret', 'response' => 'token'],
                $request->data()
            );

            return true;
        });
    }

    public function testTurnstileFailure()
    {
        option([
            'captcha_provider' => 'turnstile',
            'turnstile_secretkey' => 'secret',
        ]);
        Http::fake(Http::response(['success' => false]));

        $rule = new Captcha();
        $this->assertFalse($rule->passes('captcha', 'token'));
    }
}
