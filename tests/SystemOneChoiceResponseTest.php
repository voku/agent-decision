<?php

declare(strict_types=1);

namespace voku\AgentDecision\Tests;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use voku\AgentDecision\BoundedDecisionAdvisor;
use voku\AgentDecision\DataClassification;
use voku\AgentDecision\DecisionChoiceResult;
use voku\AgentDecision\DecisionMode;
use voku\AgentDecision\DecisionRequest;
use voku\AgentDecision\Provider\SystemOneChoiceHttpClient;

/**
 * Sends chosen response bodies through the real transport on loopback.
 */
final class SystemOneChoiceResponseTest extends TestCase
{
    private const CRITERIA = ['investigator' => 'Investigate the evidence', 'reviewer' => 'Independently review the evidence'];

    private const PROBABILITIES = '"probabilities":{"investigator":0.8,"reviewer":0.1,"none":0.1}';

    /** @var resource */
    private static $server;

    /** @var resource */
    private static $serverLog;

    private static SystemOneChoiceHttpClient $client;

    public static function setUpBeforeClass(): void
    {
        // Port 0 lets the system pick a free port; the server's first line names it.
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:0', __DIR__ . '/fixtures/systemone-server.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($server);
        self::$server = $server;
        self::$serverLog = $pipes[2];
        do {
            $line = fgets(self::$serverLog);
            self::assertIsString($line, 'The loopback fixture server did not start.');
        } while (preg_match('~\(http://127\.0\.0\.1:([0-9]+)\) started~', $line, $matches) !== 1);

        self::$client = new SystemOneChoiceHttpClient(
            'http://127.0.0.1:' . $matches[1] . '/v1/systemone',
            5000,
            true,
            'local-test-token-only',
        );
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        fclose(self::$serverLog);
        proc_close(self::$server);
    }

    public function testValidResponsesAreAccepted(): void
    {
        $choice = '"choice":"investigator",';
        foreach ([
            'fractions' => [self::answer($choice . self::PROBABILITIES), 'investigator', 0.8],
            'integers' => [self::answer($choice . '"probabilities":{"investigator":1,"reviewer":0,"none":0}'), 'investigator', 1.0],
            'null confidence' => [self::answer($choice . '"confidence":null,' . self::PROBABILITIES), 'investigator', 0.8],
            'integer confidence' => [self::answer($choice . '"confidence":1,' . self::PROBABILITIES), 'investigator', 0.8],
            'abstention' => [self::answer('"choice":"none","probabilities":{"investigator":0.1,"reviewer":0.1,"none":0.8}'), null, null],
        ] as $case => [$body, $candidate, $probability]) {
            $result = self::respond($body);
            self::assertSame($candidate, $result->candidateId, $case);
            self::assertSame($probability, $result->answerProbability, $case);
        }
    }

    /** In its own process, because PHP keeps the pattern that it compiled with pcre.jit on. */
    #[RunInSeparateProcess]
    public function testAResponseThatCannotBeCheckedIsRejectedWithItsOwnReason(): void
    {
        $answer = self::answer('"choice":"investigator",' . self::PROBABILITIES);
        $body = '{"meta":"' . str_repeat('\\\\', 800) . '",' . substr($answer, 1);
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '500');

        self::assertRejected('decision model provider response could not be checked for repeated JSON keys.', $body, 'PCRE limit');
    }

    public function testRepeatedKeysAreRejectedAnywhereInTheResponse(): void
    {
        $choice = '"choice":"investigator",';
        $answer = self::answer($choice . self::PROBABILITIES);
        foreach ([
            'choice' => self::answer('"choice":"invented",' . $choice . self::PROBABILITIES),
            'equal choice' => self::answer($choice . $choice . self::PROBABILITIES),
            'escaped choice' => self::answer('"choice":"reviewer","\u0063hoice" : "investigator",' . self::PROBABILITIES),
            'probability' => self::answer($choice . '"probabilities":{"investigator":7,"investigator":0.8,"reviewer":0.1,"none":0.1}'),
            'integer-like option' => self::answer($choice . '"probabilities":{"investigator":0.8,"1":0.1,"1":0.1}'),
            'confidence' => self::answer($choice . '"confidence":9,"confidence":0.5,' . self::PROBABILITIES),
            'answers' => '{"answers":{},' . substr($answer, 1),
            'unused field' => '{"meta":[{"id":{"x":1},"id":2}],' . substr($answer, 1),
        ] as $case => $body) {
            self::assertRejected('decision model provider response repeats a JSON key.', $body, $case);
        }
    }

    public function testEqualKeysOfDifferentObjectsAreNotRepeatedKeys(): void
    {
        $answer = self::answer('"choice":"investigator",' . self::PROBABILITIES);
        foreach ([
            'siblings' => '{"meta":[{"id":1},{"id":2}],',
            'nested' => '{"meta":{"answers":{"meta":{}},"id":1},',
            'text that looks like a key' => '{"meta":{"id":"\"id\":{","x":["id","id"],"\"id":1,"id\\\\":2},',
            'different case' => '{"Answers":1,',
        ] as $case => $prefix) {
            self::assertSame('investigator', self::respond($prefix . substr($answer, 1))->candidateId, $case);
        }
    }

    public function testRepeatedKeyKeepsTheBaseline(): void
    {
        $request = new DecisionRequest(
            criteria: self::CRITERIA,
            publicState: 'BODY ' . self::answer('"choice":"reviewer","choice":"investigator",' . self::PROBABILITIES),
            classification: DataClassification::Public,
            baselineChoice: 'reviewer',
        );

        $advice = (new BoundedDecisionAdvisor(self::$client))->advise($request, DecisionMode::Assist);
        self::assertSame('invalid_response', $advice->providerDisposition->value);
        self::assertSame('response_schema', $advice->providerError);
        self::assertSame('reviewer', $advice->suggestedChoice);
        self::assertSame('deterministic', $advice->source);
    }

    public function testMalformedDocumentsAreRejected(): void
    {
        foreach ([
            'empty body' => ['decision model provider returned invalid JSON.', ''],
            'truncated' => ['decision model provider returned invalid JSON.', '{"answers":'],
            'too deep' => ['decision model provider returned invalid JSON.', str_repeat('[', 33) . str_repeat(']', 33)],
            'scalar' => ['decision model provider response is not an object.', '"investigator"'],
            'no answers' => ['decision model provider missing answers object.', '{}'],
            'answers as text' => ['decision model provider missing answers object.', '{"answers":"decision"}'],
            'no decision' => ['decision model provider missing bounded choice.', '{"answers":{"other":{"type":"choice"}}}'],
            'no type' => ['decision model provider missing bounded choice.', '{"answers":{"decision":{"choice":"investigator",' . self::PROBABILITIES . '}}}'],
            'other type' => ['decision model provider missing bounded choice.', '{"answers":{"decision":{"type":"text","choice":"investigator",' . self::PROBABILITIES . '}}}'],
        ] as $case => [$message, $body]) {
            self::assertRejected($message, $body, $case);
        }
    }

    public function testUnknownChoicesAreRejected(): void
    {
        foreach ([
            'missing' => self::PROBABILITIES,
            'null' => '"choice":null,' . self::PROBABILITIES,
            'list' => '"choice":["investigator"],' . self::PROBABILITIES,
            'other case' => '"choice":"Investigator",' . self::PROBABILITIES,
            'integer' => '"choice":0,"probabilities":[0.8,0.1,0.1]',
            // PHP turns the key "1" into an integer.
            'integer-like' => '"choice":"1","probabilities":{"1":0.8,"reviewer":0.1,"none":0.1}',
            'only in the probabilities' => '"choice":"invented","probabilities":{"invented":0.8,"reviewer":0.1,"none":0.1}',
            'no probabilities' => '"choice":"investigator"',
            'probabilities as number' => '"choice":"investigator","probabilities":0.8',
        ] as $case => $members) {
            self::assertRejected('decision model provider returned an unknown candidate or invalid probabilities.', self::answer($members), $case);
        }
    }

    public function testProbabilitiesMustCoverExactlyTheOfferedOptions(): void
    {
        $stale = 'decision model provider returned stale candidate probabilities.';
        $nonnumeric = 'decision model provider returned a nonnumeric probability.';
        $invalid = 'decision model provider returned invalid candidate probability.';
        foreach ([
            'extra option' => [$stale, '{"investigator":0.8,"reviewer":0.1,"none":0.1,"invented":0}'],
            'extra integer-like option' => [$stale, '{"investigator":0.8,"reviewer":0.1,"none":0.1,"1":0}'],
            'none missing' => [$stale, '{"investigator":0.8,"reviewer":0.2}'],
            'option replaced' => [$nonnumeric, '{"investigator":0.8,"invented":0.1,"none":0.1}'],
            'option replaced by an integer-like one' => [$nonnumeric, '{"investigator":0.8,"1":0.1,"none":0.1}'],
            'list' => [$nonnumeric, '[0.8,0.1,0.1]'],
            'text' => [$nonnumeric, '{"investigator":"0.8","reviewer":0.1,"none":0.1}'],
            'null' => [$nonnumeric, '{"investigator":0.8,"reviewer":null,"none":0.1}'],
            'boolean' => [$nonnumeric, '{"investigator":true,"reviewer":0,"none":0}'],
            'above one' => [$invalid, '{"investigator":0.8,"reviewer":1.01,"none":0.1}'],
            'negative' => [$invalid, '{"investigator":0.8,"reviewer":0.1,"none":-0.1}'],
            'infinite' => [$invalid, '{"investigator":1e999,"reviewer":0.1,"none":0.1}'],
        ] as $case => [$message, $probabilities]) {
            self::assertRejected($message, self::answer('"choice":"investigator","probabilities":' . $probabilities), $case);
        }
    }

    public function testInvalidConfidenceIsRejected(): void
    {
        foreach (['1.1', '-0.1', '1e999', '"0.5"', 'true', '[]'] as $confidence) {
            self::assertRejected(
                'decision model answer confidence must be a finite probability.',
                self::answer('"choice":"investigator","confidence":' . $confidence . ',' . self::PROBABILITIES),
                $confidence,
            );
        }
    }

    private static function answer(string $members): string
    {
        return '{"answers":{"decision":{"type":"choice",' . $members . '}}}';
    }

    private static function respond(string $body): DecisionChoiceResult
    {
        return self::$client->decide('BODY ' . $body, self::CRITERIA, null);
    }

    private static function assertRejected(string $message, string $body, string $case): void
    {
        try {
            self::respond($body);
        } catch (UnexpectedValueException $exception) {
            self::assertSame($message, $exception->getMessage(), $case);

            return;
        }
        self::fail('Invalid response was accepted: ' . $case);
    }
}
