<?php

namespace App\Libraries;

class Username
{
    public const MAX_LENGTH = 64;

    public static function base(string $firstName, string $lastName): string
    {
        $last = self::normalize($lastName);
        if ($last === '') {
            $name = self::normalize($firstName);
        } else {
            $parts = preg_split('/\p{White_Space}+/u', $firstName, -1, PREG_SPLIT_NO_EMPTY) ?: [$firstName];
            $initials = '';
            foreach ($parts as $part) {
                $initials .= substr(self::normalize($part), 0, 1);
            }
            $name = $initials . $last;
        }

        // Reserve room for a numeric suffix when a name is already in use.
        return substr($name === '' ? 'user' : $name, 0, self::MAX_LENGTH - 10);
    }

    public static function fromFullName(string $name): string
    {
        $parts = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lastName = count($parts) > 1 ? $parts[array_key_last($parts)] : '';

        return self::base($parts[0] ?? '', $lastName);
    }

    public static function available(string $base, array $taken): string
    {
        $candidate = $base;
        for ($suffix = 2; isset($taken[$candidate]); $suffix++) {
            $candidate = $base . $suffix;
        }

        return $candidate;
    }

    private static function normalize(string $name): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII', $name);

        return preg_replace('/[^a-z0-9]/', '', strtolower($ascii === false ? $name : $ascii)) ?? '';
    }
}
