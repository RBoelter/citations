<?php

declare(strict_types=1);

namespace APP\plugins\generic\citations\tests;

use APP\plugins\generic\citations\classes\CitationsService;
use APP\plugins\generic\citations\classes\processor\CitationsProcessorInterface;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class CitationsServiceTest extends TestCase
{
    /** @var array<string, int> */
    private array $calls = [];

    /** @var array<string, array|\RuntimeException> */
    private array $answers = [];

    private Repository $cache;

    protected function setUp(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 4, 12));
        $this->cache = new Repository(new ArrayStore());
        $this->calls = ['crossref' => 0, 'scopus' => 0, 'europepmc' => 0];
        $this->answers = [
            'crossref' => ['count' => 2, 'citations' => [['doi' => '10.1/A', 'source' => 'crossref'], ['doi' => '10.1/b', 'source' => 'crossref']]],
            'scopus' => ['count' => 3, 'citations' => [['doi' => '10.1/a ', 'source' => 'scopus'], ['doi' => '10.1/c', 'source' => 'scopus'], ['doi' => '', 'source' => 'scopus']]],
            'europepmc' => ['count' => 5],
        ];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
    }

    private function service(): CitationsService
    {
        $processors = [];
        foreach (array_keys($this->calls) as $name) {
            $processors[$name] = new class ($this, $name) implements CitationsProcessorInterface {
                public function __construct(private CitationsServiceTest $test, private string $name)
                {
                }

                public function process(string $doi, array $settings): array
                {
                    return $this->test->answer($this->name);
                }
            };
        }
        return new CitationsService($processors, $this->cache);
    }

    /** Runs while a service is asked, as a request arriving at that moment would. */
    private ?\Closure $meanwhile = null;

    /** Called by the fake processors. */
    public function answer(string $name): array
    {
        $this->calls[$name]++;
        if ($this->meanwhile !== null) {
            $meanwhile = $this->meanwhile;
            $this->meanwhile = null;
            $meanwhile();
        }
        if ($this->answers[$name] instanceof \RuntimeException) {
            throw $this->answers[$name];
        }
        return $this->answers[$name];
    }

    public function testTheProviderSettingSelectsTheServices(): void
    {
        $cases = [
            'all' => ['crossref', 'scopus'],
            'crossref' => ['crossref'],
            'scopus' => ['scopus'],
            'something else' => ['crossref', 'scopus'],
        ];
        foreach ($cases as $provider => $expected) {
            $result = $this->service()->collect('10.1/x', ['provider' => $provider, 'showTotal' => '1']);
            $this->assertSame($expected, array_keys($result), $provider);
        }
    }

    public function testEuropePmcAndGoogleScholarFollowTheirSwitches(): void
    {
        $result = $this->service()->collect('10.1/x', ['provider' => 'crossref', 'showPmc' => '1', 'showGoogle' => '1', 'showTotal' => '1']);

        $this->assertSame(['crossref', 'europepmc', 'google'], array_keys($result));
        $this->assertSame(['count' => 5], $result['europepmc']);
        $this->assertTrue($result['google']);
    }

    public function testCountsAreLeftOutWhenTheTotalIsSwitchedOff(): void
    {
        $this->answers['scopus'] = ['error' => CitationsProcessorInterface::ERROR_NOT_CONFIGURED];
        foreach ([[], ['showTotal' => null], ['showTotal' => '0'], ['showTotal' => '']] as $switch) {
            $result = $this->service()->collect('10.1/x', ['provider' => 'all', 'showPmc' => '1', 'showGoogle' => '1'] + $switch);

            $this->assertArrayNotHasKey('count', $result['crossref']);
            $this->assertArrayNotHasKey('count', $result['europepmc']);
            $this->assertCount(2, $result['crossref']['citations'], 'the list stays');
            $this->assertSame(['error' => CitationsProcessorInterface::ERROR_NOT_CONFIGURED], $result['scopus']);
            $this->assertTrue($result['google']);
        }

        $result = $this->service()->collect('10.1/x', ['provider' => 'crossref', 'showTotal' => '1']);
        $this->assertSame(2, $result['crossref']['count']);
    }

    public function testScopusEntriesAlreadyListedByCrossrefAreDropped(): void
    {
        $result = $this->service()->collect('10.1/x', ['provider' => 'all', 'showTotal' => '1']);

        $this->assertSame(
            [['doi' => '10.1/c', 'source' => 'scopus'], ['doi' => '', 'source' => 'scopus']],
            $result['scopus']['citations']
        );
        $this->assertSame(3, $result['scopus']['count'], 'the count is what Scopus reports');
    }

    public function testASuccessfulResultIsCachedForADay(): void
    {
        $settings = ['provider' => 'crossref', 'showTotal' => '1'];
        $first = $this->service()->citations(1, 7, '10.1/x', $settings);

        Carbon::setTestNow(Carbon::now()->addSeconds(CitationsService::SUCCESS_TTL - 60));
        $this->assertSame($first, $this->service()->citations(1, 7, '10.1/x', $settings));
        $this->assertSame(1, $this->calls['crossref']);

        Carbon::setTestNow(Carbon::now()->addSeconds(120));
        $this->service()->citations(1, 7, '10.1/x', $settings);
        $this->assertSame(2, $this->calls['crossref']);
    }

    public function testAResultWithAFailedServiceIsCachedBriefly(): void
    {
        foreach ([CitationsProcessorInterface::ERROR_REQUEST_FAILED, CitationsProcessorInterface::ERROR_INVALID_RESPONSE] as $error) {
            $this->setUp();
            $this->answers['scopus'] = ['error' => $error];
            $settings = ['provider' => 'all', 'showTotal' => '1'];
            $this->service()->citations(1, 7, '10.1/x', $settings);

            Carbon::setTestNow(Carbon::now()->addSeconds(CitationsService::FAILURE_TTL - 60));
            $this->service()->citations(1, 7, '10.1/x', $settings);
            $this->assertSame(1, $this->calls['scopus'], $error . ': not asked again at once');

            Carbon::setTestNow(Carbon::now()->addSeconds(120));
            $this->service()->citations(1, 7, '10.1/x', $settings);
            $this->assertSame(2, $this->calls['scopus'], $error . ': asked again after the short lifetime');
        }
    }

    public function testAnUnconfiguredOrUnknownArticleIsNotAFailure(): void
    {
        foreach ([CitationsProcessorInterface::ERROR_NOT_CONFIGURED, CitationsProcessorInterface::ERROR_NOT_INDEXED] as $error) {
            $this->setUp();
            $this->answers['scopus'] = ['error' => $error];
            $settings = ['provider' => 'scopus', 'showTotal' => '1'];
            $this->service()->citations(1, 7, '10.1/x', $settings);

            Carbon::setTestNow(Carbon::now()->addSeconds(CitationsService::FAILURE_TTL + 60));
            $this->service()->citations(1, 7, '10.1/x', $settings);
            $this->assertSame(1, $this->calls['scopus'], $error);
        }
    }

    public function testTheCacheIsPerArticleJournalDoiAndSettings(): void
    {
        $settings = ['provider' => 'crossref', 'showTotal' => '1'];
        $service = $this->service();
        $service->citations(1, 7, '10.1/x', $settings);
        $service->citations(1, 8, '10.1/x', $settings);
        $service->citations(2, 7, '10.1/x', $settings);
        $service->citations(1, 7, '10.1/y', $settings);
        $service->citations(1, 7, '10.1/x', ['showList' => '1'] + $settings);
        $service->citations(1, 7, '10.1/x', $settings);

        $this->assertSame(5, $this->calls['crossref']);
    }

    public function testErrorsAreNotSentToTheBrowser(): void
    {
        $this->answers['scopus'] = ['error' => CitationsProcessorInterface::ERROR_NOT_CONFIGURED];
        $this->answers['europepmc'] = ['error' => CitationsProcessorInterface::ERROR_REQUEST_FAILED];
        $settings = ['provider' => 'all', 'showPmc' => '1', 'showTotal' => '1'];

        $result = $this->service()->citations(1, 7, '10.1/x', $settings);

        $this->assertSame(['crossref'], array_keys($result));
        $this->assertSame(2, $result['crossref']['count']);
    }

    public function testARequestArrivingDuringTheFirstFetchGetsNothingInsteadOfAskingAgain(): void
    {
        $settings = ['provider' => 'crossref', 'showTotal' => '1'];
        $service = $this->service();
        $meanwhile = null;
        $this->meanwhile = function () use ($service, $settings, &$meanwhile): void {
            $meanwhile = $service->citations(1, 7, '10.1/x', $settings);
        };

        $first = $service->citations(1, 7, '10.1/x', $settings);

        $this->assertSame([], $meanwhile);
        $this->assertSame(2, $first['crossref']['count']);
        $this->assertSame(1, $this->calls['crossref']);
    }

    public function testARequestArrivingDuringARefreshGetsTheStaleResult(): void
    {
        $settings = ['provider' => 'crossref', 'showTotal' => '1'];
        $service = $this->service();
        $old = $service->citations(1, 7, '10.1/x', $settings);

        Carbon::setTestNow(Carbon::now()->addSeconds(CitationsService::SUCCESS_TTL + 60));
        $this->answers['crossref'] = ['count' => 9, 'citations' => []];
        $meanwhile = null;
        $this->meanwhile = function () use ($service, $settings, &$meanwhile): void {
            $meanwhile = $service->citations(1, 7, '10.1/x', $settings);
        };
        $new = $service->citations(1, 7, '10.1/x', $settings);

        $this->assertSame($old, $meanwhile);
        $this->assertSame(9, $new['crossref']['count']);
        $this->assertSame(2, $this->calls['crossref'], 'one refresh only');
        $this->assertSame($new, $service->citations(1, 7, '10.1/x', $settings), 'the refreshed result is cached');
    }

    public function testAStaleResultIsKeptForAWeekOnly(): void
    {
        $settings = ['provider' => 'crossref', 'showTotal' => '1'];
        $service = $this->service();
        $service->citations(1, 7, '10.1/x', $settings);

        Carbon::setTestNow(Carbon::now()->addSeconds(CitationsService::KEEP_TTL + 60));
        $meanwhile = 'not called';
        $this->meanwhile = function () use ($service, $settings, &$meanwhile): void {
            $meanwhile = $service->citations(1, 7, '10.1/x', $settings);
        };
        $service->citations(1, 7, '10.1/x', $settings);

        $this->assertSame([], $meanwhile, 'nothing left to show while refreshing');
    }

    public function testAServiceThatFailsForTheMomentKeepsItsLastGoodAnswer(): void
    {
        $settings = ['provider' => 'all', 'showTotal' => '1'];
        $service = $this->service();
        $old = $service->citations(1, 7, '10.1/x', $settings);

        Carbon::setTestNow(Carbon::now()->addSeconds(CitationsService::SUCCESS_TTL + 60));
        $this->answers['scopus'] = ['error' => CitationsProcessorInterface::ERROR_REQUEST_FAILED];
        $this->answers['crossref'] = ['count' => 9, 'citations' => []];
        $result = $service->citations(1, 7, '10.1/x', $settings);

        $this->assertSame($old['scopus'], $result['scopus']);
        $this->assertSame(9, $result['crossref']['count']);

        Carbon::setTestNow(Carbon::now()->addSeconds(CitationsService::FAILURE_TTL + 60));
        $service->citations(1, 7, '10.1/x', $settings);
        $this->assertSame(3, $this->calls['scopus'], 'the failed service is asked again soon');
    }

    public function testAFailedRefreshDoesNotBlockTheNextOne(): void
    {
        $settings = ['provider' => 'crossref', 'showTotal' => '1'];
        $service = $this->service();
        $answer = $this->answers['crossref'];
        $this->answers['crossref'] = new \RuntimeException('boom');
        try {
            $service->citations(1, 7, '10.1/x', $settings);
            $this->fail('the exception is not swallowed');
        } catch (\RuntimeException) {
        }

        $this->answers['crossref'] = $answer;
        $this->assertSame(2, $service->citations(1, 7, '10.1/x', $settings)['crossref']['count']);
        $this->assertSame(2, $this->calls['crossref']);
    }
}
