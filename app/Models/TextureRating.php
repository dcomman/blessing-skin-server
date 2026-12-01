<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $tid
 * @property int $uid
 * @property int $rating
 */
class TextureRating extends Model
{
    protected $table = 'texture_ratings';

    protected $fillable = ['tid', 'uid', 'rating'];

    protected $casts = [
        'tid' => 'integer',
        'uid' => 'integer',
        'rating' => 'integer',
    ];

    public function texture()
    {
        return $this->belongsTo(Texture::class, 'tid');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'uid');
    }

    public static function stats(int $tid): array
    {
        $row = static::where('tid', $tid)
            ->selectRaw('COUNT(*) as count, AVG(rating) as average')
            ->first();

        $count = $row ? (int) $row->count : 0;

        return [
            'avg' => $count ? round((float) $row->average, 1) : 0.0,
            'count' => $count,
        ];
    }
}
