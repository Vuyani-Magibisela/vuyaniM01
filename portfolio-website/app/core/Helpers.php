<?php

namespace App\Core;

/**
 * Old upload records store /public/images/... even when Apache serves public/
 * as the document root. Prefix local paths once and leave remote images alone.
 */
function publicImageUrl(string $path): string
{
    $prefix = rtrim(BASE_URL, '/');
    if ($prefix !== '' && str_starts_with($path, $prefix . '/images/')) {
        return $path;
    }

    if (preg_match('~^/?(?:public/)?(images/.+)$~', $path, $match)) {
        return $prefix . '/' . $match[1];
    }

    return $path;
}
