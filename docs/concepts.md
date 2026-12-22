# Concepts, privacy and authority

This page holds the reference material that used to live in the README.

## Concepts

| Type | Role |
| --- | --- |
| `DecisionRequest` | Caller-approved canonical options (1..25), a deterministic baseline, explicit public-data classification, and `choicesRequiringEvidence` that cannot be positively recommended from public metadata |
| `BoundedDecisionAdvisor` | Validates provider output independently, preserves the baseline on provider failure, never approves or mutates anything |
| `DecisionMode` | `off` (no remote call), `rules` (caller baseline only), `shadow` (observe but do not override), `assist` (allow a bounded non-authoritative hint) |
| `DecisionModel` | Choice-provider interface |
| `Provider\SystemOneChoiceHttpClient` | **One optional** HTTP protocol adapter, not a dependency of the domain model |
| `DecisionAdvice` | Immutable receipt with `authority=advisory_only` and `lifecycle_mutation=false` |

`DecisionRequest` also rejects public state that is empty or longer than 2000 bytes, and the
reserved choice `none` as an option.

## Privacy and authority

Remote modes require an explicitly injected `DecisionModel` and a caller assertion of
`DataClassification::Public`. This enum is **not** an automatic privacy filter. Never pass private
code, customer details, credentials, paths, source diffs, emails, or Recall/Session payloads to a
provider.

For approval-like questions, mark positive actions with `choicesRequiringEvidence`; models that only
see structural public metadata cannot recommend those actions. The text in `provider_rationale` can still argue for one, also
with another choice, so never show it as a recommendation. Final authority stays in the invoking
application and named human.

## What it does not own

Task Contracts, workflow approvals, agent role discovery, GitHub/Codex/Claude-specific behavior,
agent-loop CLI entry points, Learning persistence, final human choices, or private project state.

See also [Architecture and boundaries](architecture.md).
