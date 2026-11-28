<?php

namespace App\Rules;

use Composer\CaBundle\CaBundle;
use Gregwar\Captcha\CaptchaBuilder;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class Captcha implements Rule
{
    public function passes($attribute, $value)
    {
        switch ($this->provider()) {
            case 'recaptcha':
                return $this->verifyRecaptcha($value);
            case 'tcaptcha':
                return $this->verifyTcaptcha($value);
            case 'necaptcha':
                return $this->verifyNecaptcha($value);
            case 'turnstile':
                return $this->verifyTurnstile($value);
            default:
                return $this->verifyBuiltin($value);
        }
    }

    public function message()
    {
        return trans('validation.'.$this->messageKey());
    }

    /**
     * Resolve the captcha provider from options.
     *
     * Sites upgraded from older versions only configured reCAPTCHA and
     * never set the "captcha_provider" option, so fall back to reCAPTCHA
     * when its secret key is present to keep their behaviour unchanged.
     */
    protected function provider()
    {
        $provider = option('captcha_provider', 'builtin');
        if ($provider == 'builtin' && option('recaptcha_secretkey')) {
            return 'recaptcha';
        }

        return $provider;
    }

    protected function messageKey()
    {
        return $this->provider() == 'builtin' ? 'captcha' : $this->provider();
    }

    protected function verifyBuiltin($value)
    {
        $builder = new CaptchaBuilder(session()->pull('captcha'));

        return $builder->testPhrase($value);
    }

    protected function verifyRecaptcha($value)
    {
        return Http::asForm()
            ->withOptions(['verify' => CaBundle::getSystemCaRootBundlePath()])
            ->post('https://www.recaptcha.net/recaptcha/api/siteverify', [
                'secret' => option('recaptcha_secretkey'),
                'response' => $value,
            ])
            ->json()['success'] ?? false;
    }

    /**
     * Tencent Cloud Captcha (TCaptcha).
     * The front-end submits a JSON payload containing ticket and randstr.
     */
    protected function verifyTcaptcha($value)
    {
        $payload = $this->decodePayload($value);
        if (empty($payload['ticket'])) {
            return false;
        }

        $response = Http::withOptions(['verify' => CaBundle::getSystemCaRootBundlePath()])
            ->get('https://ssl.captcha.qq.com/ticket/verify', [
                'aid' => option('tcaptcha_app_id'),
                'AppSecretKey' => option('tcaptcha_secret_key'),
                'Ticket' => $payload['ticket'],
                'Randstr' => $payload['randstr'] ?? '',
            ]);

        return ($response->json()['r'] ?? null) === 0;
    }

    /**
     * NetEase Yidun CAPTCHA (NE-Captcha v2 secondary validation).
     * The front-end submits a JSON payload containing the validate value.
     */
    protected function verifyNecaptcha($value)
    {
        $payload = $this->decodePayload($value);
        if (empty($payload['validate'])) {
            return false;
        }

        $params = [
            'captchaId' => option('necaptcha_captcha_id'),
            'validate' => $payload['validate'],
            'user' => '',
            'version' => 'v2',
            'timestamp' => (string) now()->getTimestampMs(),
            'nonce' => Str::random(32),
            'secretId' => option('necaptcha_secret_id'),
        ];
        // Signature: concatenate parameters sorted by key as "key=value",
        // append the secretKey, then take the MD5 digest.
        $toSign = '';
        ksort($params);
        foreach ($params as $key => $param) {
            $toSign .= $key.'='.$param;
        }
        $params['signature'] = md5($toSign.option('necaptcha_secret_key'));

        $response = Http::asForm()
            ->post('https://c.dun.163.com/api/v2/validate', $params);

        return ($response->json()['result'] ?? null) === true;
    }

    /**
     * Cloudflare Turnstile.
     */
    protected function verifyTurnstile($value)
    {
        return (Http::asForm()
            ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => option('turnstile_secretkey'),
                'response' => $value,
            ])
            ->json()['success'] ?? null) === true;
    }

    protected function decodePayload($value)
    {
        if (!is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
