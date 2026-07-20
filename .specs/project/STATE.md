# State

**Last Updated:** 2026-07-20T00:00:00-03:00
**Current Work:** Project status review — synced stale docs with actual shipped state (see AD-002).

---

## Recent Decisions (Last 60 days)

### AD-003: Cartão subscribe smoke test found and fixed a real snake_case/camelCase field bug (2026-07-20)

**Decision:** Ran the pending manual smoke test for the Cartão flow directly against the real Asaas
sandbox (`AsaasBillingProvider::subscribe(method: Cartao)`, via `php artisan tinker`, DB wrapped in
a rolled-back transaction, sandbox subscription cancelled after — no residue). Found that
`SubscribeRequest`/`BillingController` validate and forward `credit_card`/`credit_card_holder_info`
in **snake_case** (`holder_name`, `expiry_month`, `expiry_year`, `cpf_cnpj`, `postal_code`,
`address_number`), but `AsaasClient::createSubscription` passed those arrays straight into the
Asaas request body untranslated — Asaas's actual API requires **camelCase**
(`holderName`, `expiryMonth`, `expiryYear`, `cpfCnpj`, `postalCode`, `addressNumber`). Confirmed via
real sandbox call: request failed with `invalid_creditCard` errors ("Informe o nome do portador",
"...mês de vencimento...", "...ano de vencimento...") — every real Cartão subscribe attempt in
production would have failed with a 422.
**Fix**: added `AsaasClient::mapCreditCardKeys()`/`mapCreditCardHolderInfoKeys()` translating
snake_case → camelCase at the Asaas API boundary (`app/Services/Asaas/AsaasClient.php`). Re-ran the
same sandbox smoke test after the fix — subscription created successfully (`status: ACTIVE`),
cancelled cleanly. Strengthened `AsaasClientTest::test_create_subscription_credit_card_body_shaped`
to use the real snake_case input shape and assert the translated camelCase keys, so this can't
regress silently again (the bug was invisible to all prior tests because they either passed
already-camelCase fixtures or only asserted `isset($body['creditCard'])` without checking key
names). Also fixed a stale docblock on `AsaasBillingProvider::subscribeCartao()` that still
described the fictional Asaas JS SDK tokenization (superseded by B-001).
**Reason:** This is exactly the class of bug mocked HTTP tests structurally cannot catch — the
"manual smoke test / no JS runner" todo (see Todos) was raised for this exact risk.
**Impact:** `subscribe(method: Cartao)` now works correctly end-to-end against the real Asaas API.
The pending manual-smoke-test Todo below is now closed.

### AD-002: Roadmap/spec docs synced with actual code state (2026-07-20)

**Decision:** Corrected `.specs/project/ROADMAP.md` and two spec.md files that were stale relative
to code: v0.4.0 Multi-Session Appointments was marked 🟡 in-progress but is fully shipped (T01–T19
complete, 1459 tests green, zero `ServicePackage*` residue outside historical migrations); v0.5.1
Asaas Payment Methods (Cartão+Boleto) was marked 🔵 not-implemented but is fully shipped and tested
(`SubscribeCardFlowTest`, `SubscribeBoletoFlowTest`, `AsaasBillingProviderSubscribe{Card,Boleto}Test`).
Also corrected `asaas-payment-methods/spec.md` PAY-002, which still described the fictional
"Asaas JS SDK" tokenization flow superseded by B-001.
**Reason:** Discovered during a full project-status analysis (`composer run test`,
`npm run check:imports`, `npm run build` all green) — docs hadn't been updated after these features
actually shipped.
**Impact:** ROADMAP.md now shows only two real open items: v0.5.1's manual Cartão sandbox smoke
test (see Todos) and the PCI/SAQ-D review (see Deferred Ideas). No code changes were needed —
this was a docs-only correction.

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

- [x] ~~Manual smoke test of the Cartão checkout flow in sandbox~~ — done 2026-07-20 at the
      backend/Asaas-API layer (no browser tool available to drive `SubscribeModal.vue` visually;
      confirmed `AsaasBillingProvider::subscribe(method: Cartao)` end-to-end against the real
      sandbox instead). Found and fixed a real bug — see AD-003. The Vue component itself
      (`SubscribeModal.vue::submitCartao()`) still hasn't been visually exercised in a browser.
