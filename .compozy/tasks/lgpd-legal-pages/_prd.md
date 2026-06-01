# PRD: LGPD Legal Pages

## Overview

Neezor currently has placeholder legal pages (empty markdown stubs), a disabled terms acceptance feature, and no consent tracking infrastructure. This exposes the business to LGPD non-compliance risk — the company cannot prove users consented to data processing terms. This feature delivers LGPD-compliant Privacy Policy and Terms of Service documents, a verifiable consent tracking system, and self-service data rights tools for users.

**Primary users**: Brazilian beauty salon owners registering and using the Neezor platform.

## Goals

- Launch LGPD-compliant Privacy Policy and Terms of Service documents in Portuguese
- Establish audit-ready consent records for every user (version, timestamp, IP, user agent)
- Enable self-service LGPD data rights (access, correction, export, deletion)
- Implement re-consent flow for existing users when terms change materially
- Achieve zero actionable LGPD findings from legal review

## User Stories

- **As a new salon owner**, I want to read the Terms of Service and Privacy Policy during registration so I know what I'm agreeing to before creating my account
- **As a registered user**, I want to be notified when terms change and re-accept them so my consent stays valid
- **As a registered user**, I want to download a copy of my data so I can exercise my portability right
- **As a registered user**, I want to correct my personal information or delete my account so I can exercise my LGPD rights
- **As a business owner**, I want to access clear legal pages from the website footer so I can review policies at any time

## Core Features

**F1 — Legal content pages (Terms of Service + Privacy Policy)**
- Rewrite `resources/markdown/terms.md` and `resources/markdown/policy.md` with full LGPD-compliant content in Portuguese
- Terms of Service must cover: service description, license scope, payment terms, liability limitations, termination, dispute resolution (Brazilian law/forum)
- Privacy Policy must cover: data controller identity, data collected, processing purposes, legal bases (contract performance + consent), data sharing, retention period, all Art. 18 LGPD rights, DPO contact, cookie notice
- Pages rendered at `/terms-of-service` and `/privacy-policy` via existing Jetstream Vue components

**F2 — Consent tracking (consent_logs)**
- Record every terms acceptance event: user ID, terms version, policy version, timestamp, IP address, user agent
- Provide audit trail for LGPD Art. 8º §2º compliance (burden of proof on controller)
- New acceptance required when terms version increments

**F3 — Acceptance checkbox on registration**
- Enable Jetstream's `termsAndPrivacyPolicyFeature` (currently commented out)
- Checkbox with links to Terms and Privacy pages, mandatory to proceed
- On submission, persist consent record in consent_logs

**F4 — Re-consent flow for existing users**
- Gentle block: banner notification → after grace period → soft block (cannot access app until re-accepting)
- Triggered when `terms_version` in consent_logs is older than current published version
- Banner shows what changed (summary of updates)
- After re-acceptance, redirect to previous page

**F5 — Self-service data rights**
- Dashboard page "Meus Dados" (My Data) with:
  - Data export: download user profile data as JSON/CSV
  - Data correction: edit name, phone, email, document
  - Account deletion: already exists via Jetstream, link to it
- Privacy Policy documents these rights and the self-service channels

**F6 — Legal links in website footer**
- Replace `href="#"` placeholders on Welcome.vue with real links to `/termos-de-uso` and `/politica-de-privacidade`
- Footer visible on all unauthenticated pages

## User Experience

**Registration flow (new user):**
1. User fills registration form (name, email, password, phone, document)
2. User sees checkbox: "Li e aceito os [Termos de Uso] e a [Política de Privacidade]"
3. Checkbox links open in new tab
4. User must check to submit
5. On submit: consent record created → user created → authenticated → redirected to dashboard

**Re-consent flow (existing user on terms change):**
1. Admin publishes new terms version
2. Existing users with outdated consent see banner on next page load
3. Banner: "Atualizamos nossos Termos de Uso. [Revisar mudanças] — [Aceitar]"
4. After 7 days without acceptance: full-page overlay, cannot proceed without accepting
5. On accept: new consent record created, banner disappears

**Data rights flow:**
1. User navigates to dashboard → "Meus Dados"
2. Sees current personal information with edit capability
3. "Exportar dados" button → downloads JSON file
4. "Excluir conta" → redirects to Jetstream account deletion flow

## High-Level Technical Constraints

- Legal documents must be written in Portuguese
- Must comply with Lei Geral de Proteção de Dados (Law 13.709/2018)
- Consent tracking records must be stored permanently (statute of limitations for LGPD enforcement)
- Documents should be versioned so consent links to a specific version
- Existing Jetstream authentication flow must not break

## Non-Goals (Out of Scope)

- Data processing relationship between salon and its end customers (salon is controller, Neezor is operator — addressed separately)
- Cookie consent banner or cookie preference center
- DPO public contact page (DPO contact goes in Privacy Policy text only)
- Multi-language support (Portuguese only)
- Email notifications for re-consent (in-app banner only for MVP)
- GDPR compliance (Brazilian LGPD only)

## Phased Rollout Plan

Since Approach A (full suite in one release) was selected, delivery is a single phase.

**MVP (Phase 1):**
- All features F1 through F6 delivered simultaneously
- Consent tracking operational from day one
- Legal documents reviewed by a Brazilian privacy lawyer before launch

**Success criteria to close:**
- All six core features implemented and tested
- Consent records being created on registration
- Re-consent flow working end-to-end
- Self-service data export and correction functional
- Legal documents approved by lawyer
- Existing tests pass (RegistrationTest, auth tests)
- No regression in registration flow

## Success Metrics

- **New user acceptance**: 100% of new registrations complete consent flow
- **Re-consent completion**: >90% of affected users re-accept within 7-day grace period
- **Support tickets**: Zero data-rights-related support tickets (users can self-serve)
- **Legal compliance**: Zero LGPD violations identified in legal review
- **Churn from re-consent**: <3% of users abandon the app due to re-consent flow

## Risks and Mitigations

| Risk | Mitigation |
|------|------------|
| Legal documents may need multiple lawyer review rounds | Start legal review early, in parallel with implementation |
| Re-consent gentle block may cause user frustration | Clear communication in banner showing what changed; 7-day grace period before block |
| Consent tracking adds friction to registration | Single mandatory checkbox is minimal friction; competitive standard |
| Existing users never consented to anything (legacy gap) | All existing users will be asked to accept new terms on first login after deploy |
| IP and user agent storage raises its own privacy concern | Disclose in Privacy Policy; store only for compliance purposes |

## Architecture Decision Records

- [ADR-001: Full compliance suite approach](adrs/adr-001.md) — Selected one-release delivery of documents, tracking, self-service, and re-consent flow over phased or minimal alternatives
- [ADR-002: Direct relationship scope](adrs/adr-002.md) — Legal documents cover only Neezor ↔ salon owner relationship, not salon's end customers
- [ADR-003: Self-service data rights](adrs/adr-003.md) — All Art. 18 LGPD rights exercisable via dashboard (export, edit, delete) rather than email-only requests
- [ADR-004: Mandatory re-consent with gentle block](adrs/adr-004.md) — Existing users must re-accept changed terms; 7-day grace period then soft block

## Open Questions

- Which Brazilian privacy lawyer will review the documents? Budget and timeline?
- Should terms be versioned with URL slugs (e.g., `/termos/v1`, `/termos/v2`) or a single URL with database-stored version number?
- Will the DPO be an internal person or an external service (e.g., LGPDReady)?
