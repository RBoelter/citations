<?php

namespace APP\plugins\generic\citations\classes\form;

/**
 * The settings form never sends a stored secret back to the browser. Its
 * secret fields therefore arrive empty unless the user typed a new value, and
 * an empty field means "keep what is stored". Removing a stored secret takes
 * an explicit tick in the field's "remove" checkbox.
 */
class StoredSecrets
{
    /** Secret setting => name of its "remove the stored value" checkbox */
    public const FIELDS = [
        'scopusKey' => 'clearScopusKey',
        'crossrefPwd' => 'clearCrossrefPwd',
    ];

    /**
     * @param array $input The submitted settings, secrets usually empty
     * @param array $stored The settings stored so far
     *
     * @return array The input with every secret resolved
     */
    public static function merge(array $input, array $stored): array
    {
        foreach (self::FIELDS as $secret => $clear) {
            $typed = trim((string) ($input[$secret] ?? ''));
            if (!empty($input[$clear])) {
                $input[$secret] = '';
            } elseif ($typed !== '') {
                $input[$secret] = $typed;
            } else {
                $input[$secret] = (string) ($stored[$secret] ?? '');
            }
            unset($input[$clear]);
        }
        return $input;
    }

    /**
     * @return array<string, bool> Secret setting => whether a value is stored
     */
    public static function storedFlags(array $stored): array
    {
        $flags = [];
        foreach (array_keys(self::FIELDS) as $secret) {
            $flags[$secret] = trim((string) ($stored[$secret] ?? '')) !== '';
        }
        return $flags;
    }
}
