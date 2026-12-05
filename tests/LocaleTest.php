<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use PHPUnit\Framework\TestCase;

/**
 * Every plugin locale key used in a template or in PHP code exists in every
 * locale, and the settings text no longer promises a behaviour the form does
 * not have.
 */
class LocaleTest extends TestCase
{
    private const LOCALES = ['de', 'en', 'es', 'pt'];

    /** @return string[] */
    private static function keysIn(string $locale): array
    {
        preg_match_all('/^msgid "(plugins\.generic\.citations\.[^"]+)"/m', file_get_contents(dirname(__DIR__) . "/locale/{$locale}/locale.po"), $matches);
        return $matches[1];
    }

    /** @return string[] */
    private static function usedKeys(): array
    {
        $root = dirname(__DIR__);
        $files = array_merge(
            glob($root . '/templates/*.tpl'),
            glob($root . '/*.php'),
            glob($root . '/classes/*.php'),
            glob($root . '/classes/*/*.php')
        );
        $keys = [];
        foreach ($files as $file) {
            preg_match_all('/plugins\.generic\.citations\.[a-z.]+[a-z]/', file_get_contents($file), $matches);
            $keys = array_merge($keys, $matches[0]);
        }
        return array_values(array_unique($keys));
    }

    public function testEveryUsedKeyExistsInEveryLocale(): void
    {
        $used = self::usedKeys();
        $this->assertContains('plugins.generic.citations.scopus.clear', $used, 'the scan finds template keys');

        foreach (self::LOCALES as $locale) {
            $this->assertSame([], array_values(array_diff($used, self::keysIn($locale))), "missing in {$locale}");
        }
    }

    public function testNoLocaleMentionsTheBlueBorder(): void
    {
        foreach (self::LOCALES as $locale) {
            $po = file_get_contents(dirname(__DIR__) . "/locale/{$locale}/locale.po");
            foreach (['blue border', 'blauen Rand', 'borde azul', 'borda azul'] as $phrase) {
                $this->assertStringNotContainsString($phrase, $po, $locale);
            }
        }
    }
}
