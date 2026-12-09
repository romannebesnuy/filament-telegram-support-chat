<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Support;

use Illuminate\Support\HtmlString;

/**
 * Renders message text as safe HTML: escape first, then turn URLs into links
 * and keep line breaks. Text is stored raw and only escaped on output.
 */
final class MessageText
{
    private const string TRAILING_PUNCTUATION = '.,!?;:)]}\'"»';

    public static function toHtml(string $text): HtmlString
    {
        $escaped = e($text);

        $linked = preg_replace_callback(
            '~\bhttps?://[^\s<]+~iu',
            function (array $match): string {
                $url = $match[0];
                $trailing = '';

                while ($url !== '' && str_contains(self::TRAILING_PUNCTUATION, mb_substr($url, -1))) {
                    $trailing = mb_substr($url, -1).$trailing;
                    $url = mb_substr($url, 0, -1);
                }

                // e() turns quotes into entities; drop a trailing entity fragment too.
                if (preg_match('/(&(?:quot|#0?39|amp);)+$/', $url, $entity) === 1) {
                    $trailing = $entity[0].$trailing;
                    $url = substr($url, 0, -strlen($entity[0]));
                }

                if ($url === '' || preg_match('~^https?://$~i', $url) === 1) {
                    return $match[0];
                }

                return '<a href="'.$url.'" target="_blank" rel="noopener noreferrer nofollow">'.$url.'</a>'.$trailing;
            },
            $escaped,
        ) ?? $escaped;

        return new HtmlString(nl2br($linked, false));
    }
}
