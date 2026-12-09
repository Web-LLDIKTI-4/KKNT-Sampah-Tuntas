<?php

namespace App\Support;

/**
 * Hitung kata dari HTML editor. Aturan harus sama dengan countWords() di JS:
 * tag jadi spasi, entity di-decode, kata = token non-spasi yang memuat huruf/angka.
 */
class WordCount
{
    public static function fromHtml(?string $html): int
    {
        $text = preg_replace('/<[^>]*>/', ' ', (string) $html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $tokens = preg_split('/[\s\x{00A0}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return count(array_filter($tokens, fn ($t) => preg_match('/[\p{L}\p{N}]/u', $t)));
    }
}
