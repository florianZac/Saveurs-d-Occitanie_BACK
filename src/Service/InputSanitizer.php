<?php

namespace App\Service;

class InputSanitizer
{
    public function sanitizeString(?string $value, int $maxLength = 255): string
    {
        $value = $value ?? '';
        $value = strip_tags($value);
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        return mb_substr(trim($value), 0, $maxLength);
    }
}
