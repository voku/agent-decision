# Architecture and boundaries

The separation is intentional:

```text
agent-loop (caller)
  -> discovers authorised options and deterministic baseline
  -> classifies outgoing state as public (or does NOT transmit)
  -> chooses protected positive actions and final human gate
  -> agent-decision (pure advisory receipt)
       -> optional DecisionModel adapter
       -> validated suggestion / abstain / fallback
  -> caller keeps final selection and all lifecycle authority
```

`agent-decision` must **not** import `voku/agent-loop`, `agent-ui`, agents/hosts, or private task context. The local provider is one adapter. Do not rename shared concepts after a vendor.

Modes: `off` (no remote call), `rules` (caller baseline only), `shadow` (observe but do not override), `assist` (allow bounded non-authoritative hint).

Caller requirements: canonical choices; explicit public-data classification; evidence-protected positive actions (approve, acknowledge, accept risk, supersede, persist Learning); human approval when required. Provider output is untrusted. Unknown IDs, stale sets, non-finite and out-of-range probabilities cannot become hints. The HTTP adapter also refuses a response in which any object repeats a key, because PHP would keep only the last value. `provider_probability` in the receipt is the provider's own value for its choice. Timeouts or errors retain the caller's baseline.

**Probabilities.** The HTTP adapter refuses a response whose probabilities do not add up to 1. Providers round each value, so it allows what rounding to two decimals can explain: up to 0.005 per option, `none` included, but a 0 cannot stand for less than 0. It never rescales a value.

**A choice that is not the most probable option.** Probable and desirable are different things: the probabilities do not say what a wrong choice costs. An action that succeeds in 90% of cases and costs €100,000 when it fails can be a worse choice than one that succeeds in 80% and costs €100. (Such success rates belong into the rationale. They are not the probabilities of the response, which share out 1 among the options.) The adapter therefore accepts a less probable choice, `none` included, if the answer explains it, and refuses it otherwise:

```json
{"answers": {"decision": {
  "type": "choice",
  "choice": "reviewer",
  "probabilities": {"investigator": 0.6, "reviewer": 0.3, "none": 0.1},
  "rationale": "A needless review costs an hour, a needless investigation a day."
}}}
```

- `rationale` is an addition of this package to the `/v1/systemone` answer. A plain decision model returns the most probable option and no text, so nothing changes for it. The request does not mention the rule. Whoever runs a provider that may choose a less probable option has to know it.
- For the most probable option it is optional. If it is there, it has to be text of at most 2000 bytes; otherwise the response is refused. The HTTP adapter treats `null` and text of only spaces, control and format characters as no rationale.
- Another `DecisionModel` has the same limit, but has to pass `null` instead of blank text, because `DecisionChoiceResult` refuses that. Only the HTTP adapter sees all probabilities, so only it can ask for a rationale.
- The receipt shows it as `provider_rationale`, but does not say whether the choice was the most probable option. For a choice in `choicesRequiringEvidence` it shows neither the choice nor the rationale. The rationale of another choice, or of `none`, is shown and can still argue for such an option.
- The package checks only that the text is there. Whether it supports the choice is for the caller or a human to judge. It is untrusted text: do not put it into a prompt as an instruction.

The receipt reports a response with invalid content as `response_schema`. The exception of `SystemOneChoiceHttpClient::decide()` names the reason.

An explicitly configured URL is a **privileged operator setting**, not an arbitrary value from end users or model output. The HTTP adapter requires HTTPS except opt-in numeric loopback for deterministic tests. An operator must separately restrict outbound networking: this transport does not implement a complete DNS-rebinding or egress policy.

Normal CI has no provider secret and never relies on paid API responses. A future live provider experiment must execute only trusted main-branch code with an explicitly approved GitHub Environment, public fixtures, and sanitized receipts.

The extracted package is experimental until real paired/crossover runs show an observable benefit and a stable consumer release exists. No automatic release, version claim, approval, or merge is implied.
