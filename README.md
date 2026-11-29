# agent-decision

**A small, provider-neutral PHP 8.3+ library that returns bounded, advisory-only decision
recommendations for callers that keep every workflow decision themselves.**

> **Status: experimental, released as 0.1.0. agent-loop main no longer integrates it.**
> Extracted from [agent-loop PR #1044](https://github.com/voku/agent-loop/pull/1044) and
> [issue #646](https://github.com/voku/agent-loop/issues/646). agent-loop removed that optional
> integration in [agent-loop#1312](https://github.com/voku/agent-loop/pull/1312) on main; released
> agent-loop 0.20.113 still depends on this package. The integration was removed because the
> real-provider experiment ([#4](https://github.com/voku/agent-decision/issues/4)) was retired without
> being run. Real-model value is therefore **unproven, not disproven**. Neither localhost tests nor
> model confidence demonstrate improved engineering decisions.

- The caller supplies the options and a deterministic baseline; the library never invents choices.
- Provider output is untrusted and validated; on any failure the caller's baseline is preserved.
- Every receipt says `authority=advisory_only` and `lifecycle_mutation=false`. Nothing is approved or mutated.
- The default mode is `off`: no network, no provider, no credentials discovered from the environment.

Part of the [Agent Loop](https://github.com/voku/agent-loop) toolchain: owns an experimental,
advisory-only bounded-choice helper; currently used by no first-party integration on agent-loop main.

## Install

Requires PHP `^8.3` and no runtime dependencies.

```bash
composer require voku/agent-decision
```

## Quickstart

```php
<?php

declare(strict_types=1);

use voku\AgentDecision\BoundedDecisionAdvisor;
use voku\AgentDecision\DataClassification;
use voku\AgentDecision\DecisionMode;
use voku\AgentDecision\DecisionRequest;

$request = new DecisionRequest(
    criteria: [
        'investigator' => 'Find the relevant owner and evidence.',
        'reviewer' => 'Independently review the current evidence.',
    ],
    publicState: '{"task_type":"public_issue","candidate_count":2}',
    classification: DataClassification::Public,
    baselineChoice: null,
);

// Default is OFF; no network or provider is configured.
$advice = (new BoundedDecisionAdvisor())->advise($request, DecisionMode::Off);
var_export($advice->toArray());
```

Output:

```text
array (
  'schema_version' => '1.0',
  'authority' => 'advisory_only',
  'lifecycle_mutation' => false,
  'mode' => 'off',
  'disposition' => 'abstain',
  'suggested_choice' => NULL,
  'source' => 'deterministic',
  'provider_disposition' => 'not_enabled',
  'provider_observed_choice' => NULL,
  'provider_probability' => NULL,
  'provider_error' => NULL,
)
```

With `baselineChoice: 'reviewer'` and `DecisionMode::Rules`, the same call returns
`disposition => 'suggest'`, `suggested_choice => 'reviewer'`, `source => 'deterministic'`.

## Concepts

| Type | Role |
| --- | --- |
| `DecisionRequest` | Caller-approved canonical options (1..25), a deterministic baseline, explicit public-data classification, and `choicesRequiringEvidence` that cannot be positively recommended from public metadata |
| `BoundedDecisionAdvisor` | Validates provider output independently, preserves the baseline on provider failure, never approves or mutates anything |
| `DecisionMode` | `off` (no remote call), `rules` (caller baseline only), `shadow` (observe but do not override), `assist` (allow a bounded non-authoritative hint) |
| `DecisionModel` | Choice-provider interface |
| `Provider\SystemOneChoiceHttpClient` | **One optional** HTTP protocol adapter, not a dependency of the domain model |
| `DecisionAdvice` | Immutable receipt with `authority=advisory_only` and `lifecycle_mutation=false` |

### Privacy and authority

Remote modes require an explicitly injected `DecisionModel` and a caller assertion of
`DataClassification::Public`. This enum is **not** an automatic privacy filter. Never pass private
code, customer details, credentials, paths, source diffs, emails, or Recall/Session payloads to a
provider.

For approval-like questions, mark positive actions with `choicesRequiringEvidence`; models that only
see structural public metadata cannot recommend those actions. Final authority stays in the invoking
application and named human.

## What it does not own

Task Contracts, workflow approvals, agent role discovery, GitHub/Codex/Claude-specific behavior,
agent-loop CLI entry points, Learning persistence, final human choices, or private project state.

## Documentation

- [Architecture and boundaries](docs/architecture.md)
- [Experiment protocol](docs/experiments.md)
- [First real decision experiment: operator runbook](docs/first-real-run.md)
- [Evidence ledger](docs/evidence-ledger.md): observed CI/host behavior, kept separate from unproven
  engineering improvements. No real-provider quality or economic advantage is claimed.

## Part of the Agent Loop toolchain

Each package owns one concern and can be used on its own. [`voku/agent-loop`](https://github.com/voku/agent-loop) composes them into one governed workflow.

| Package | Owns |
| --- | --- |
| [agent-loop](https://github.com/voku/agent-loop) | Task Contracts, lifecycle, next actions, validation and review gates |
| [agent-kanban](https://github.com/voku/agent-kanban) | Git-native Markdown board and card semantics |
| [agent-session](https://github.com/voku/agent-session) | Per-task working memory, decisions and checkpoints |
| [agent-map](https://github.com/voku/agent-map) | Read-only repository symbol maps and typed edit plans |
| [agent-edit](https://github.com/voku/agent-edit) | Transactional, verified application of edit plans |
| [agent-graph](https://github.com/voku/agent-graph) | Deterministic SQLite graph index and runtime |
| [agent-recall-compiler](https://github.com/voku/agent-recall-compiler) | Bounded task context (Recall) and prompt recipes |
| [agent-learning](https://github.com/voku/agent-learning) | Reviewable findings, proposals and durable guidance |
| [agent-skills](https://github.com/voku/agent-skills) | Portable engineering skills for coding agents |
| [agent-ui](https://github.com/voku/agent-ui) | Local server-rendered control plane for humans |
| **[agent-decision](https://github.com/voku/agent-decision)** | Experimental bounded, advisory-only decision helper |
| [agent-dotfiles](https://github.com/voku/agent-dotfiles) | Shell dotfiles for non-interactive agent shells |

## Development

```bash
composer install
composer ci   # PHPUnit, PHPStan, PHP-CS-Fixer check
```

GitHub Actions additionally tests the real HTTP adapter against a deterministic local server for
success, abstention, malformed responses, oversized responses, HTTP failures, and timeout, across
PHP 8.3–8.5. No paid provider key is required.

## License

[MIT](LICENSE)
