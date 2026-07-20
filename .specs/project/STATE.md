# State

**Last Updated:** 2026-07-20T00:00:00-03:00
**Current Work:** asaas-integration-hardening — T1–T10 (P0/P1 done, T1/T4 blocked on user decision)

---

## Recent Decisions (Last 60 days)

### AD-001: Asaas webhook auth mechanism confirmed as-is (2026-07-20)

**Decision:** Keep the current webhook auth mechanism — static token in the `asaas-access-token`
header, compared via `hash_equals` in `AsaasWebhookAuth` middleware. No change to HMAC-signed
payloads.
**Reason:** Confirmed against official Asaas docs (docs.asaas.com/docs/autenticação,
docs.asaas.com/docs/sobre-os-webhooks): Asaas's own recommended mechanism IS a static
authentication token sent in the `asaas-access-token` header, validated server-side. There is no
HMAC-payload-signing option in their webhook model.
**Trade-off:** None — this was already the correct implementation, just unconfirmed until now.
**Impact:** ASAAS-HARD-08 closed with no code change required.

---

## Active Blockers

### B-001: Asaas has no client-side card tokenization SDK — `useAsaasSdk.ts` is built on a false premise

**Discovered:** 2026-07-20, during ASAAS-HARD-02/03 investigation (T1).
**Impact:** High — blocks the entire Cartão (credit card) payment method (v0.5.1), which is
currently live-facing in `SubscribeModal.vue`. Confirmed via official Asaas docs
(docs.asaas.com/docs/pci-dss-1): "Asaas does not provide the 'Client-Side Tokenization' option via
front-end... recommended that your application be certified in SAQ-D." Card tokenization is a
direct REST call (`POST /v3/creditCard/tokenizeCreditCard`) or raw card data sent to
`POST /v3/subscriptions`/`POST /v3/payments` — always via the merchant's own backend, never a
browser-side SDK like Stripe.js.

Concretely: `resources/js/composables/useAsaasSdk.ts` loads a script from
`https://cdn.asaas.com/asaas.js` and calls `window.Asaas.card.tokenize(...)` — neither the script
nor that global API exist. `SubscribeModal.vue` calls `ensureLoaded()` before tokenizing
(`resources/js/Components/Billing/SubscribeModal.vue:118-121`), so every real attempt to subscribe
by Cartão almost certainly fails at that `ensureLoaded()` call (script 404 → load error) — the
Cartão checkout path is very likely broken end-to-end today.

Separately, `app/Http/Requests/SubscribeRequest.php` already validates raw
`credit_card.number`/`credit_card.ccv` fields server-side, meaning the backend is already built to
accept raw card data directly (matching Asaas's actual model) — the fictional SDK is the only
piece standing between the current code and Asaas's real, supported integration pattern.
**Workaround:** None shipped. Card payment method should be considered non-functional until
resolved.
**Resolution:** Needs a user decision on redesign approach (see options presented in chat
2026-07-20). Tracked as tasks.md T1/T4 in `.specs/features/asaas-integration-hardening/`. Once
decided: delete `useAsaasSdk.ts`, update `SubscribeModal.vue` to submit card fields directly to the
existing `POST /api/billing/subscribe` endpoint (already accepts them), fix the UI copy on line 373
of `SubscribeModal.vue` that incorrectly claims card numbers don't reach the backend, and flag the
SAQ-D PCI compliance implication to the business owner (raw card data will transiently pass through
the Laravel backend on every card subscribe — not persisted, but in the request path).

---

## Lessons Learned

### L-001: `.specs/features/asaas-payment-methods/spec.md` assumed a client-side Asaas SDK that doesn't exist

**Context:** The original v0.5.1 spec (PAY-002) required "Front carrega Asaas JS SDK; dados do
cartão NÃO saem do client como PAN" — this was based on an unverified assumption, not confirmed
against Asaas's actual API capabilities before implementation.
**Problem:** The Knowledge Verification Chain (codebase → project docs → official docs) wasn't
followed before writing the original card-payment spec; the implementation shipped code that calls
a non-existent SDK.
**Solution:** Confirmed the real Asaas model via official docs before touching this again (see
B-001).
**Prevents:** Future specs for any external payment/SDK integration should verify the vendor's
actual client-side capabilities against official docs BEFORE writing acceptance criteria that
assume a specific integration pattern (e.g., "tokenized via JS SDK").

---

## Deferred Ideas

- [ ] Full PCI/SAQ-D compliance review of the card payment path once B-001 is resolved — captured
      during: asaas-integration-hardening.

---

## Todos

- [ ] Resolve B-001 (card SDK redesign) with the user, then complete tasks.md T1/T4/T10 in
      `.specs/features/asaas-integration-hardening/`.
