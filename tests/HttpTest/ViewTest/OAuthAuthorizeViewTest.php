<?php

namespace Tests;

use App\Models\User;

/**
 * Passport 13 不再自带授权页，7.0.1 应急补的 blade 把文案写死成英文，
 * 并且把 scope 的翻译 key 原样输出（页面上能看到 auth.oauth.scope.user.read）。
 * 7.1.0 换回继承 auth.base 的 twig，这里锁住三件事：文案来自语言包、
 * scope key 被翻译、表单字段符合 Passport 13 的 auth_token 协议。
 */
class OAuthAuthorizeViewTest extends TestCase
{
    protected function render(): string
    {
        app()->setLocale('zh_CN');

        return view('oauth.authorize', [
            'user' => User::factory()->create(),
            'client' => (object) ['name' => 'Demo App'],
            'scopes' => [
                (object) ['description' => 'auth.oauth.scope.user.read'],
                (object) ['description' => 'auth.oauth.scope.closet.read'],
            ],
            'authToken' => 'dummy-auth-token',
            'request' => request(),
        ])->render();
    }

    public function testCopyComesFromLanguageFiles()
    {
        $html = $this->render();

        $this->assertStringContainsString(trans('auth.oauth.authorization.title'), $html);
        $this->assertStringContainsString(trans('auth.oauth.authorization.button'), $html);
        $this->assertStringContainsString(trans('auth.oauth.authorization.permissions'), $html);
        $this->assertStringContainsString(trans('general.cancel'), $html);
        $this->assertStringContainsString('Demo App', $html);
    }

    public function testScopeDescriptionsAreTranslated()
    {
        $html = $this->render();

        $this->assertStringContainsString(trans('auth.oauth.scope.user.read'), $html);
        $this->assertStringContainsString(trans('auth.oauth.scope.closet.read'), $html);
        $this->assertStringNotContainsString('auth.oauth.scope.', $html);
    }

    public function testFormSpeaksPassport13()
    {
        $html = $this->render();

        $this->assertSame(2, substr_count($html, 'name="auth_token"'));
        $this->assertStringContainsString('name="_method" value="DELETE"', $html);
        $this->assertStringContainsString('name="_token"', $html);
    }
}
