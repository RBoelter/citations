<?php

namespace APP\plugins\generic\citations\classes\processor;

/**
 * Titles from the services can carry markup such as <i> or <sup>. The browser
 * shows every value as text, so the markup is removed here.
 */
final class CitationText
{
    /**
     * Removes tags but, unlike strip_tags(), keeps a "<" or ">" that does not
     * belong to one: strip_tags() turns "p<0.05 and n>3" into "p3" and
     * "x <= y" into "x ".
     */
    public static function plain(string $text): string
    {
        return trim(preg_replace('/<\/?[a-zA-Z][^<>]*>/', '', $text) ?? $text);
    }
}
