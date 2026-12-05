<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use APP\plugins\generic\citations\classes\form\StoredSecrets;
use PHPUnit\Framework\TestCase;

class StoredSecretsTest extends TestCase
{
    private const STORED = ['scopusKey' => 'old-key', 'crossrefPwd' => 'old-pwd', 'crossrefUser' => 'user'];

    public function testAnEmptyFieldKeepsTheStoredValue(): void
    {
        foreach (['', '   ', null] as $empty) {
            $merged = StoredSecrets::merge(['scopusKey' => $empty, 'crossrefPwd' => $empty, 'crossrefUser' => 'user'], self::STORED);

            $this->assertSame('old-key', $merged['scopusKey']);
            $this->assertSame('old-pwd', $merged['crossrefPwd']);
        }
    }

    public function testATypedValueReplacesTheStoredOne(): void
    {
        $merged = StoredSecrets::merge(['scopusKey' => ' new-key ', 'crossrefPwd' => 'new-pwd'], self::STORED);

        $this->assertSame('new-key', $merged['scopusKey']);
        $this->assertSame('new-pwd', $merged['crossrefPwd']);
    }

    public function testTheRemoveBoxDeletesTheStoredValue(): void
    {
        $merged = StoredSecrets::merge(['scopusKey' => '', 'clearScopusKey' => '1', 'crossrefPwd' => ''], self::STORED);

        $this->assertSame('', $merged['scopusKey']);
        $this->assertSame('old-pwd', $merged['crossrefPwd'], 'only the ticked one');

        $merged = StoredSecrets::merge(['scopusKey' => 'typed', 'clearScopusKey' => '1', 'crossrefPwd' => '', 'clearCrossrefPwd' => '1'], self::STORED);
        $this->assertSame('', $merged['scopusKey'], 'the box wins over a typed value');
        $this->assertSame('', $merged['crossrefPwd']);
    }

    public function testTheRemoveBoxesAreNotStored(): void
    {
        $merged = StoredSecrets::merge(['scopusKey' => '', 'clearScopusKey' => '1', 'clearCrossrefPwd' => null, 'provider' => 'all'], self::STORED);

        $this->assertSame(['scopusKey', 'provider', 'crossrefPwd'], array_keys($merged));
        $this->assertSame('all', $merged['provider']);
    }

    public function testNothingStoredStaysEmpty(): void
    {
        $merged = StoredSecrets::merge(['scopusKey' => '', 'crossrefPwd' => ''], []);

        $this->assertSame('', $merged['scopusKey']);
        $this->assertSame('', $merged['crossrefPwd']);
    }

    public function testStoredFlags(): void
    {
        $this->assertSame(['scopusKey' => true, 'crossrefPwd' => true], StoredSecrets::storedFlags(self::STORED));
        $this->assertSame(['scopusKey' => false, 'crossrefPwd' => false], StoredSecrets::storedFlags(['scopusKey' => ' ', 'crossrefPwd' => null]));
        $this->assertSame(['scopusKey' => false, 'crossrefPwd' => false], StoredSecrets::storedFlags([]));
    }
}
