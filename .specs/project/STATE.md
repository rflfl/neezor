# State

**Last Updated:** 2026-07-20T00:00:00-03:00
**Current Work:** asaas-integration-hardening — all 8 gaps closed (T1–T10 done)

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

*(none open)*

## Resolved Blockers

### B-001: Asaas has no client-side card tokenization SDK — `useAsaasSdk.ts` is built on a false premise

**Discovered:** 2026-07-20, during ASAAS-HARD-02/03 investigation (T1). Confirmed via official Asaas
docs (docs.asaas.com/docs/pci-dss-1): "Asaas does not provide the 'Client-Side Tokenization' option
via front-end... recommended that your application be certified in SAQ-D." `useAsaasSdk.ts` loaded
a script (`https://cdn.asaas.com/asaas.js`) and called `window.Asaas.card.tokenize(...)` — neither
existed, so the Cartão checkout path was very likely broken end-to-end in production.
**Resolved:** 2026-07-20. User chose the backend pass-through option — the only pattern Asaas
actually supports, and the backend (`SubscribeRequest`/`AsaasClient::createSubscription`) already
accepted raw card fields, so this was the smallest correct fix. `useAsaasSdk.ts` deleted;
`SubscribeModal.vue::submitCartao()` now submits raw card fields directly to
`POST /api/billing/subscribe`. UI copy on the Cartão form corrected to describe the real data path
(HTTPS to our backend, not persisted, never sent to a third party from the browser). Removed the
now-dead `https://*.asaas.com` CSP allowance from `SecurityHeaders` (`script-src`/`connect-src`).
**PCI note:** raw card data now visibly transits the Laravel backend on every Cartão subscribe (not
persisted, but present in the request). This was already effectively true — the fictional SDK never
protected it — but a SAQ-D compliance review is a business follow-up; see Deferred Ideas below.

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

- [ ] Full PCI/SAQ-D compliance review of the card payment path (raw card data transits the
      Laravel backend on Cartão subscribe) — captured during: asaas-integration-hardening (B-001).

---

## Todos

- [ ] Manual smoke test of the Cartão checkout flow in sandbox (no JS test runner in this repo to
      automate it) — confirm `SubscribeModal.vue::submitCartao()` end-to-end after the B-001 fix.
