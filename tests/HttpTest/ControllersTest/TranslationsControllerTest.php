<?php

namespace Tests;

use App\Models\User;
use App\Services\Translations\JavaScript;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\TranslationLoader\LanguageLine;

class TranslationsControllerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function testIndex()
    {
        $line = LanguageLine::create([
            'group' => 'general',
            'key' => 'submit',
            'text' => ['en' => 'submit'],
        ]);

        $this->get('/admin/i18n/en/lines')
            ->assertOk()
            ->assertSee('general')
            ->assertSee('submit');
    }

    public function testIndexUnknownLocaleAborts404()
    {
        $this->get('/admin/i18n/xx_NOT_INSTALLED/lines')->assertNotFound();
    }

    public function testCreate()
    {
        // Request validation
        $this->post('/admin/i18n/en/lines', [])->assertSessionHasErrors(['group', 'key', 'text']);
        $this->post('/admin/i18n/en/lines', ['group' => 'general'])->assertSessionHasErrors(['key', 'text']);
        $this->post('/admin/i18n/en/lines', ['group' => 'general', 'key' => 'submit'])
            ->assertSessionHasErrors(['text']);

        // Only front-end lines need the compiled JS cache reset.
        $this->spy(JavaScript::class, function ($spy) {
            $spy->shouldReceive('resetTime')->with('en')->once();
        });

        $this->post('/admin/i18n/en/lines', [
            'group' => 'front-end',
            'key' => 'general.submit',
            'text' => 'submit',
        ])->assertRedirect('/admin/i18n/en/lines')->assertSessionHas('success');

        $this->assertEquals('submit', trans('front-end.general.submit'));

        $line = LanguageLine::where('group', 'front-end')->where('key', 'general.submit')->first();
        $this->assertNotNull($line);
        $this->assertEquals('submit', $line->getTranslation('en'));
    }

    public function testUpdate()
    {
        $this->spy(JavaScript::class, function ($spy) {
            $spy->shouldReceive('resetTime')->with('en')->once();
        });

        $line = LanguageLine::create([
            'group' => 'front-end',
            'key' => 'general.submit',
            'text' => ['en' => 'submit'],
        ]);

        $this->putJson('/admin/i18n/en/lines/'.$line->id)
            ->assertJsonValidationErrors('text');

        $this->putJson('/admin/i18n/en/lines/'.$line->id, ['text' => 's'])
            ->assertRedirect('/admin/i18n/en/lines')
            ->assertSessionHas('success');

        $this->assertEquals('s', trans('front-end.general.submit'));
    }

    public function testUpdateUnknownLocaleAborts404()
    {
        $line = LanguageLine::create([
            'group' => 'general',
            'key' => 'submit',
            'text' => ['en' => 'submit'],
        ]);

        $this->putJson('/admin/i18n/xx_NOT_INSTALLED/lines/'.$line->id, ['text' => 's'])
            ->assertNotFound();
    }

    public function testDelete()
    {
        $this->spy(JavaScript::class, function ($spy) {
            $spy->shouldReceive('resetTime')->with('en')->once();
        });

        $line = LanguageLine::create([
            'group' => 'front-end',
            'key' => 'general.submit',
            'text' => ['en' => 'submit'],
        ]);

        $this->deleteJson('/admin/i18n/en/lines/'.$line->id)
            ->assertRedirect('/admin/i18n/en/lines')
            ->assertSessionHas('success');

        $this->assertNull(LanguageLine::find($line->id));
        $this->assertEquals('Submit', trans('front-end.general.submit'));
    }
}
