<?php

namespace App\Http\Controllers;

use App\Models\Player;
use App\Models\Texture;
use App\Models\User;
use App\Services\ImageCompat;
use Blessing\Minecraft;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class TextureController extends Controller
{
    /**
     * Build an image response from cached plain data.
     *
     * The file cache store only allows scalars and arrays to be
     * deserialized (config/cache.php `serializable_classes`). Caching a
     * Response object here would turn it into __PHP_Incomplete_Class on
     * the next hit and break every preview/avatar with a 500.
     */
    protected function cachedImage(string $key, Carbon $expiresAt, callable $render)
    {
        $data = Cache::remember($key, $expiresAt, $render);

        return response($data['bytes'], 200)
            ->header('Content-Type', $data['content_type'])
            ->setLastModified(Carbon::createFromTimestamp($data['last_modified']));
    }

    /**
     * Keep preview/avatar render time bounded for high-resolution skins.
     *
     * `blessing/texture-renderer` walks the source pixel-by-pixel with nested
     * loops scaled by `hd_ratio = width / 64`. A 1024x512 skin takes ~40s to
     * render (vs ~2.5s for a native 64x64 one), which blows PHP's 30s limit
     * and, when several previews load at once, starves the whole php-fpm pool
     * so that unrelated pages return 504. The renderer only ever produces a
     * small preview/avatar, so downsampling the source to 64px wide loses no
     * visible detail while restoring native render cost.
     */
    protected function normalizeSource(string $bytes): string
    {
        if (!option('downscale_large_textures', true)) {
            return $bytes;
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false || imagesx($source) <= 64) {
            if ($source !== false) {
                imagedestroy($source);
            }

            return $bytes;
        }

        $width = 64;
        $height = max(32, (int) round(imagesy($source) * $width / imagesx($source)));
        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled(
            $target, $source, 0, 0, 0, 0,
            $width, $height, imagesx($source), imagesy($source)
        );
        imagedestroy($source);

        ob_start();
        imagepng($target);
        $normalized = ob_get_clean();
        imagedestroy($target);

        return $normalized;
    }

    public function __construct()
    {
        $this->middleware('cache.headers:public;max_age='.option('cache_expire_time'))
            ->only(['json']);

        $this->middleware('cache.headers:etag;public;max_age='.option('cache_expire_time'))
            ->only([
                'preview',
                'raw',
                'texture',
                'avatarByPlayer',
                'avatarByUser',
                'avatarByTexture',
            ]);
    }

    public function json($player)
    {
        $player = Player::where('name', $player)->firstOrFail();
        $isBanned = $player->user->permission === User::BANNED;
        abort_if($isBanned, 403, trans('general.player-banned'));

        return response()->json($player)->setLastModified($player->last_modified);
    }

    public function previewByHash(Minecraft $minecraft, Request $request, $hash)
    {
        $texture = Texture::where('hash', $hash)->firstOrFail();

        return $this->preview($minecraft, $request, $texture);
    }

    public function preview(Minecraft $minecraft, Request $request, Texture $texture)
    {
        $tid = $texture->tid;
        $hash = $texture->hash;
        $usePNG = $request->has('png') || !(imagetypes() & IMG_WEBP);
        $format = $usePNG ? 'png' : 'webp';

        $disk = Storage::disk('textures');
        abort_if($disk->missing($hash), 404);

        $height = (int) $request->query('height', 200);
        $now = Carbon::now();

        // The height is part of the key so different sizes never share a render.
        return $this->cachedImage(
            'preview-t'.$tid.'-h'.$height."-$format",
            option('enable_preview_cache') ? $now->addYear() : $now->addMinute(),
            function () use ($minecraft, $disk, $texture, $hash, $height, $usePNG) {
                $file = $this->normalizeSource($disk->get($hash));
                if ($texture->type === 'cape') {
                    $image = $minecraft->renderCape($file, $height);
                } else {
                    $image = $minecraft->renderSkin($file, 12, $texture->type === 'alex');
                }

                $fmt = $usePNG ? 'png' : 'webp';

                return [
                    'bytes' => ImageCompat::encodeBytes(ImageCompat::makeGd($image), $fmt),
                    'content_type' => ImageCompat::mediaType($fmt),
                    'last_modified' => $disk->lastModified($hash),
                ];
            }
        );
    }

    public function raw($tid)
    {
        abort_unless(option('allow_downloading_texture'), 403);

        $texture = Texture::findOrFail($tid);

        return $this->texture($texture->hash);
    }

    public function texture(string $hash)
    {
        $disk = Storage::disk('textures');
        abort_if($disk->missing($hash), 404);

        $lastModified = Carbon::createFromTimestamp($disk->lastModified($hash));

        return response($disk->get($hash))
            ->withHeaders([
                'Content-Type' => 'image/png',
                'Content-Length' => $disk->size($hash),
            ])
            ->setLastModified($lastModified);
    }

    public function avatarByPlayer(Minecraft $minecraft, Request $request, $name)
    {
        $player = Player::where('name', $name)->firstOrFail();

        return $this->avatar($minecraft, $request, $player->skin);
    }

    public function avatarByUser(Minecraft $minecraft, Request $request, $uid)
    {
        $texture = Texture::find(optional(User::find($uid))->avatar);

        return $this->avatar($minecraft, $request, $texture);
    }

    public function avatarByHash(Minecraft $minecraft, Request $request, $hash)
    {
        $texture = Texture::where('hash', $hash)->first();

        return $this->avatar($minecraft, $request, $texture);
    }

    public function avatarByTexture(Minecraft $minecraft, Request $request, $tid)
    {
        $texture = Texture::find($tid);

        return $this->avatar($minecraft, $request, $texture);
    }

    protected function avatar(Minecraft $minecraft, Request $request, ?Texture $texture)
    {
        if (!empty($texture) && $texture->type !== 'steve' && $texture->type !== 'alex') {
            return abort(422);
        }

        $size = (int) $request->query('size', 100);
        $mode = $request->has('3d') ? '3d' : '2d';
        $usePNG = $request->has('png') || !(imagetypes() & IMG_WEBP);
        $format = $usePNG ? 'png' : 'webp';

        $disk = Storage::disk('textures');
        if (is_null($texture) || $disk->missing($texture->hash)) {
            // TODO: refactor
            $fmt = $usePNG ? 'png' : 'webp';

            return response(ImageCompat::encodeBytes(
                ImageCompat::makeGd(resource_path("misc/textures/avatar$mode.png"))->resize($size, $size),
                $fmt
            ), 200)->header('Content-Type', ImageCompat::mediaType($fmt));
        }

        $hash = $texture->hash;
        $now = Carbon::now();

        return $this->cachedImage(
            'avatar-'.$mode.'-t'.$texture->tid.'-s'.$size."-$format",
            option('enable_avatar_cache') ? $now->addYear() : $now->addMinute(),
            function () use ($minecraft, $disk, $hash, $size, $mode, $usePNG) {
                $file = $this->normalizeSource($disk->get($hash));
                if ($mode === '3d') {
                    $image = $minecraft->render3dAvatar($file, 25);
                } else {
                    $image = $minecraft->render2dAvatar($file, 25);
                }

                $fmt = $usePNG ? 'png' : 'webp';

                return [
                    'bytes' => ImageCompat::encodeBytes(
                        ImageCompat::makeGd($image)->resize($size, $size), $fmt
                    ),
                    'content_type' => ImageCompat::mediaType($fmt),
                    'last_modified' => $disk->lastModified($hash),
                ];
            }
        );
    }
}
