<?php

namespace App\Content;

final class HtmlSanitizer
{
    public static function sanitize(string $html): string
    {
        return htmLawed($html, [
            'safe' => 1,
            'elements' => '*+iframe-meta-style-link',
            'deny_attribute' => 'style,srcdoc',
            'comment' => 1,
            'cdata' => 1,
        ]);
    }
}
