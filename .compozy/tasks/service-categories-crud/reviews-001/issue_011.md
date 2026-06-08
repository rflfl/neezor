---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: resources/js/Pages/Services.vue
line: 36
severity: low
author: claude-code
provider_ref:
---

# Issue 011: Services.vue uses a `search` value with no corresponding input

## Review Comment

`resources/js/Pages/Services.vue:36` sends `search` in every list request:

```ts
const data = await api.get(`/services?search=${search.value}`);
```

But the template has no `<input>` bound to `search` (lines 117-252 of the file were reviewed). The `search` ref is declared at line 12 but never displayed or updated. Every list call hits the backend with `?search=` (empty), which the controller's `->when($request->search, ...)` short-circuits — no functional impact, but the orphan state is misleading and the round-trip wastes a few characters.

**Suggested fix:** either add a search input next to the header, or remove the `search` ref and the query parameter. Given the PRD does not require search on the services list (it has only an `active` filter, not a search field), the simpler option is to remove the orphan state:

```ts
// Remove `const search = ref('')` and the `?search=${search.value}` query.
const data = await api.get('/services');
```

## Triage

- Decision: `VALID`
- Root cause: `Services.vue:12` declares `const search = ref('')` and `fetchServices()` sends `?search=${search.value}` (line 36), but the template never binds an `<input>` to that ref. The backend controller already short-circuits on empty string, so the orphan state has no functional impact but leaks an empty query parameter on every request.
- Fix approach: Remove the orphan `search` ref and inline the URL as `/services` (no query string). PRD does not list a search field for the services page.
- Notes: A future PRD revision that asks for a search field can re-add the ref and the input together.
