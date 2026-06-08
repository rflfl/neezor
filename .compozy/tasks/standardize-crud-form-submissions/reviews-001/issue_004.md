---
provider: manual
pr:
round: 1
round_created_at: 2026-06-04T20:59:16Z
status: resolved
file: resources/js/Pages/Packages.vue
line: 462
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: Sell modal shows customer ID instead of name after selection

## Review Comment

In `Packages.vue`, the sell-package modal (lines 426–520) lets the user search and select a customer. When a customer is clicked (line 454), the handler sets `sellForm.customer_id = c.id`, clears the `customers` array, and sets `searchCustomer` to `c.name`. The "Cliente selecionado" badge below the search input (line 461–463) renders correctly with the customer's name initially (because `searchCustomer` is set to the name).

However, the moment the user types anything into the search field (or clicks anywhere that triggers `searchCustomers` to re-populate the dropdown), the badge switches to displaying the raw `sellForm.customer_id` value (a numeric ID like `42`) instead of the resolved customer name. This is because the template (line 462) binds `{{ sellForm.customer_id }}` directly:

```vue
<div v-if="sellForm.customer_id && !customers.find(c => c.id === sellForm.customer_id)" class="mt-2 p-2 bg-teal-600/10 text-teal-600 rounded-lg text-sm">
  Cliente selecionado: {{ sellForm.customer_id }}
</div>
```

The intent is clearly to show the customer name (the styling, the surrounding context, and the placeholder logic all suggest this), but the binding is wrong.

Fix: keep a `selectedCustomer` ref alongside `sellForm.customer_id` and bind the display to the name. The handler at line 454 should set both:

```ts
const selectedCustomer = ref<any>(null);

// In the search-results click handler:
@click="selectedCustomer = c; sellForm.customer_id = c.id; customers = []; searchCustomer = c.name"
```

And the template becomes:

```vue
<div v-if="selectedCustomer" class="mt-2 p-2 bg-teal-600/10 text-teal-600 rounded-lg text-sm">
  Cliente selecionado: {{ selectedCustomer.name }}
</div>
```

This is a UX bug with user-visible impact (displaying a raw database ID is confusing and unprofessional). It pre-existed the refactor (the original `useForm` implementation had the same issue), but the refactor was a natural opportunity to fix it.

## Triage

- Decision: `VALID` — Displaying a raw database ID to the end user is a UX bug. The badge was bound to `sellForm.customer_id` (the numeric ID) instead of the customer's name.
- Root cause: The original implementation lost the customer object after selection, retaining only the ID. The reactive `customers` array was cleared on selection, so subsequent searches could not resolve the ID back to a name.
- Fix applied: Added a `selectedCustomer` ref that holds the full customer object on selection. The badge is now bound to `selectedCustomer.name` and is independent of the dropdown state.
- Files changed:
  - `resources/js/Pages/Packages.vue:14` — added `const selectedCustomer = ref<any>(null);`
  - `resources/js/Pages/Packages.vue:141-154` — `openSellModal` and `closeSellModal` reset `selectedCustomer.value = null`
  - `resources/js/Pages/Packages.vue:454` — search-results click handler sets `selectedCustomer = c`
  - `resources/js/Pages/Packages.vue:461-463` — badge template now binds to `selectedCustomer.name`
- Verified: `npm run build` exits 0.
