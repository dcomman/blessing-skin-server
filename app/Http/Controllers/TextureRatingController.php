<?php

namespace App\Http\Controllers;

use App\Models\Texture;
use App\Models\TextureRating;
use Illuminate\Http\Request;

class TextureRatingController extends Controller
{
    public function store(Request $request, Texture $texture)
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        TextureRating::updateOrCreate(
            ['tid' => $texture->tid, 'uid' => auth()->id()],
            ['rating' => (int) $data['rating']],
        );

        return json(
            trans('skinlib.rating.success'),
            0,
            TextureRating::stats($texture->tid),
        );
    }
}
