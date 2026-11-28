<?php

namespace App\Services;

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Image;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * Thin adapter keeping the v2-style call sites working on intervention/image
 * v4, which removed Image::make(), ImageManagerStatic and the facade.
 * See docs/02 section 3.1 (intervention/image 2.7.2 -> 4.x).
 */
class ImageCompat
{
    public static function makeGd($source): Image
    {
        return (new ImageManager(new GdDriver()))->decode($source);
    }

    public static function makeImagick($source): Image
    {
        return (new ImageManager(new ImagickDriver()))->decode($source);
    }

    /** Return HTTP-ready bytes in the requested format (png/webp). */
    public static function encodeBytes(ImageInterface $image, string $format, int $quality = 100): string
    {
        $encoder = $format === 'webp' ? new WebpEncoder($quality) : new PngEncoder();

        return $image->encode($encoder)->toString();
    }

    public static function mediaType(string $format): string
    {
        return $format === 'webp' ? 'image/webp' : 'image/png';
    }

    public static function canvas(int $width, int $height): Image
    {
        return (new ImageManager(new GdDriver()))->createImage($width, $height);
    }
}
