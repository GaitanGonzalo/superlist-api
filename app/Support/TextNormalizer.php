<?php

namespace App\Support;

class TextNormalizer
{
    public static function upper(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return $trimmed;
        }

        return mb_strtoupper($trimmed, 'UTF-8');
    }

    /**
     * Normalize selected string keys in an array payload to UTF-8 UPPERCASE.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public static function upperKeys(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key])) {
                $data[$key] = self::upper($data[$key]);
            }
        }

        return $data;
    }
}
