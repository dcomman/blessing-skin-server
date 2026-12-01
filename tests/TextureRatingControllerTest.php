<?php

namespace Tests;

use App\Models\Texture;
use App\Models\TextureRating;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;

class TextureRatingControllerTest extends TestCase
{
    use DatabaseTransactions;

    public function testGuestsCannotRate()
    {
        $texture = Texture::factory()->create();

        $this->putJson(route('texture.rating', $texture), ['rating' => 5])
            ->assertUnauthorized();
    }

    public function testRateTexture()
    {
        $user = User::factory()->create();
        $texture = Texture::factory()->create();

        $this->actingAs($user)
            ->putJson(route('texture.rating', $texture), ['rating' => 5])
            ->assertJson(['code' => 0])
            ->assertJsonPath('data.avg', 5)
            ->assertJsonPath('data.count', 1);

        $this->assertDatabaseHas('texture_ratings', [
            'tid' => $texture->tid,
            'uid' => $user->uid,
            'rating' => 5,
        ]);
    }

    public function testRatingMustBeBetweenOneAndFive()
    {
        $user = User::factory()->create();
        $texture = Texture::factory()->create();

        foreach ([0, 6, -1, 'abc'] as $invalid) {
            $this->actingAs($user)
                ->putJson(route('texture.rating', $texture), ['rating' => $invalid])
                ->assertJsonValidationErrors('rating');
        }

        $this->assertSame(0, TextureRating::where('tid', $texture->tid)->count());
    }

    public function testRatingIsUpsertedPerUser()
    {
        $user = User::factory()->create();
        $texture = Texture::factory()->create();

        $this->actingAs($user)
            ->putJson(route('texture.rating', $texture), ['rating' => 5])
            ->assertJsonPath('data.count', 1);

        $this->actingAs($user)
            ->putJson(route('texture.rating', $texture), ['rating' => 2])
            ->assertJsonPath('data.avg', 2)
            ->assertJsonPath('data.count', 1);

        $this->assertSame(1, TextureRating::where('tid', $texture->tid)->count());
    }

    public function testAverageAcrossUsers()
    {
        $texture = Texture::factory()->create();

        $this->actingAs(User::factory()->create())
            ->putJson(route('texture.rating', $texture), ['rating' => 5]);
        $this->actingAs(User::factory()->create())
            ->putJson(route('texture.rating', $texture), ['rating' => 4]);

        $this->assertSame(
            ['avg' => 4.5, 'count' => 2],
            TextureRating::stats($texture->tid),
        );
    }

    public function testShowPageExposesRatingInfo()
    {
        Storage::fake('textures');
        Fakes\Filter::fake();

        $user = User::factory()->create();
        $texture = Texture::factory()->create();
        Storage::disk('textures')->put($texture->hash, '');

        $this->actingAs($user)
            ->putJson(route('texture.rating', $texture), ['rating' => 3]);

        $this->actingAs($user)
            ->get('/skinlib/show/'.$texture->tid)
            ->assertViewHas('extra.rating', [
                'avg' => 3.0,
                'count' => 1,
                'mine' => 3,
            ]);
    }
}
