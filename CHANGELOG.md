# Changelog

This package is experimental, see the status in the [README](README.md).

## [Unreleased]

## [0.2.0] - 2026-12-23

### Added

- A provider may explain its choice in the new optional member `rationale`. The receipt shows the text as `provider_rationale`, and `DecisionAdvice` as `$providerRationale`. It is the provider's own, untrusted text: the package only checks that it is there, not whether it is convincing.

### Changed

- `SystemOneChoiceHttpClient` refuses a response whose probabilities cannot add up to 1, apart from rounding. They are never rescaled.
- It refuses a choice that is not the most probable option, unless the response gives a `rationale`.

### Fixed

- `SystemOneChoiceHttpClient` refuses a response that repeats a JSON key. Before, the last value won silently, so an unknown choice or a probability of 7 became a hint if a valid value for the same key followed.

With every refused response the advisor keeps the caller's baseline, as before.

## [0.1.0] - 2026-11-15

- First release, extracted from `voku/agent-loop`.

[Unreleased]: https://github.com/voku/agent-decision/compare/0.2.0...HEAD
[0.2.0]: https://github.com/voku/agent-decision/compare/0.1.0...0.2.0
[0.1.0]: https://github.com/voku/agent-decision/releases/tag/0.1.0
