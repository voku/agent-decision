<?php

declare(strict_types=1);

namespace voku\AgentDecision;

use UnexpectedValueException;

final readonly class DecisionChoiceResult
{
    /** Valid UTF-8 that is more than spaces, control and format characters. @internal */
    public const string NONBLANK_TEXT = '/[^\p{Z}\p{C}]/u';

    /**
     * @param string|null $rationale the provider's own words, so untrusted text; null if it gave none
     *
     * @throws UnexpectedValueException when the rationale is blank, too long or not UTF-8
     */
    public function __construct(
        public ?string $candidateId,
        public ?float $answerProbability,
        public ?string $rationale = null,
    ) {
        if ($rationale !== null && (strlen($rationale) > 2000 || preg_match(self::NONBLANK_TEXT, $rationale) !== 1)) {
            throw new UnexpectedValueException('Decision rationale must be nonblank UTF-8 text of at most 2000 bytes.');
        }
    }
}
