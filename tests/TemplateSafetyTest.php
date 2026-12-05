<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use PHPUnit\Framework\TestCase;

/**
 * Templates and the browser script cannot run without OJS, so the rules that
 * keep them safe are checked on their source.
 */
class TemplateSafetyTest extends TestCase
{
    private static function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__) . '/' . $path);
    }

    public function testTheDoiIsAlwaysUrlEscapedInLinks(): void
    {
        $template = self::source('templates/citations.tpl');

        $this->assertSame(2, preg_match_all('/\{\$citationsDoi\|escape:\'url\'\}/', $template), 'Google Scholar and Europe PMC link');
        $this->assertSame(0, preg_match('/\{\$citationsDoi(?!\|escape:\'url\')/', $template), 'every use is escaped');
    }

    public function testTheEndpointIsCalledWithTheSubmissionIdNotTheDoi(): void
    {
        $template = self::source('templates/citations.tpl');

        $this->assertMatchesRegularExpression('/\{url page="citations" op="get" path=\$citationsSubmissionId\}/', $template);
        $this->assertStringNotContainsString('urlArgs', $template);
        $this->assertStringNotContainsString('doi=', $template);
    }

    public function testStoredSecretsAreNeverWrittenIntoTheSettingsForm(): void
    {
        $template = self::source('templates/settings.tpl');

        foreach (['scopusKey', 'crossrefPwd'] as $secret) {
            $this->assertMatchesRegularExpression('/\{fbvElement type="text" password="true" id="' . $secret . '" value="" autocomplete="new-password"/', $template, 'empty, and no browser autofill');
            $this->assertStringNotContainsString('$' . $secret, $template);
        }
    }

    public function testTheFormAndItsFieldAreaHaveDifferentIds(): void
    {
        $template = self::source('templates/settings.tpl');

        preg_match_all('/\bid="([^"]+)"/', $template, $ids);
        $this->assertContains('citationsSettings', $ids[1]);
        $this->assertSame(array_unique($ids[1]), $ids[1], 'ids are unique');
    }

    public function testTheScriptNeverWritesHtml(): void
    {
        $script = self::source('js/citations.js');

        foreach (['innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write'] as $sink) {
            $this->assertStringNotContainsString($sink, $script);
        }
    }
}
