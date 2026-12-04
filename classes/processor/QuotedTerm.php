<?php

namespace APP\plugins\generic\citations\classes\processor;

/**
 * Scopus (DOI("..."), REF("...")) and Europe PMC (REF:"...") get the DOI as a
 * quoted term of a search query. A quote or a backslash in it would end the
 * term early and turn the rest of the value into search syntax, as in
 * x") OR TITLE("anything. Such a value is not searched at all.
 */
final class QuotedTerm
{
    public static function canQuote(string $value): bool
    {
        return !str_contains($value, '"') && !str_contains($value, '\\');
    }
}
