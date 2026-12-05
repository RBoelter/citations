<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use APP\plugins\generic\citations\classes\processor\CitationText;
use PHPUnit\Framework\TestCase;

class CitationTextTest extends TestCase
{
    public function testTagsAreRemovedAndComparisonsKept(): void
    {
        $cases = [
            'A study of <i>E. coli</i>' => 'A study of E. coli',
            'H<sub>2</sub>O and x<sup>2</sup>' => 'H2O and x2',
            '<mml:math><mml:mi>x</mml:mi></mml:math> values' => 'x values',
            // strip_tags() gives "Effects at p3", "p" and "x ".
            'Effects at p<0.05 and n>3' => 'Effects at p<0.05 and n>3',
            'p<.05' => 'p<.05',
            'Effects at p < 0.05 and n > 3' => 'Effects at p < 0.05 and n > 3',
            'x <= y >= z' => 'x <= y >= z',
            '  padded  ' => 'padded',
            '' => '',
        ];
        foreach ($cases as $in => $expected) {
            $this->assertSame($expected, CitationText::plain((string) $in), (string) $in);
        }
    }
}
