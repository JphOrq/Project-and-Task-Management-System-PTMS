<?php

namespace App\Libraries;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class ProfilePhoto
{
    public const MIN_BYTES = 50_000;
    public const MAX_BYTES = 1_000_000;
    public const MIME_TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
    private const MAX_PIXELS = 16_000_000;

    public static function response(ResponseInterface $response, ?array $photo): ResponseInterface
    {
        if (empty($photo['profile_photo']) || !isset($photo['photo_format'])
            || !in_array($photo['photo_format'], self::MIME_TYPES, true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $extension = substr($photo['photo_format'], strlen('image/'));

        return $response->download('profile-photo.' . $extension, $photo['profile_photo'])->inline()->noCache()
            ->setHeader('Content-Type', $photo['photo_format'])
            ->setHeader('X-Content-Type-Options', 'nosniff');
    }

    public static function validSize(int $bytes): bool
    {
        return $bytes >= self::MIN_BYTES && $bytes <= self::MAX_BYTES;
    }

    public static function mimeType(string $photo): ?string
    {
        if (!self::validSize(strlen($photo))) {
            return null;
        }
        $info = @getimagesizefromstring($photo);
        $mime = self::MIME_TYPES[$info[2] ?? 0] ?? null;
        if ($mime === null || $info[0] < 1 || $info[1] < 1 || $info[0] > intdiv(self::MAX_PIXELS, $info[1])) {
            return null;
        }

        return @imagecreatefromstring($photo) === false ? null : $mime;
    }
}
