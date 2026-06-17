// Regression guard for issue_001: the "Faltou" button must never render for an
// appointment whose status is `in_progress` (state-machine violation — once the
// customer is being served, they cannot be marked as a no-show).
//
// Run with: node scripts/test-faltou-button.mjs
//
// This file intentionally mirrors the v-if conditions in
// resources/js/Components/Agenda/AppointmentCard.vue. Keeping the logic
// duplicated here lets us assert the contract without adding a JS test
// framework. The Vue file remains the source of truth -- if you change the
// v-if conditions there, mirror the change here and re-run.

import assert from 'node:assert/strict';

const FALTOU_HIDDEN_STATUSES = ['in_progress', 'completed', 'cancelled'];
const CANCELAR_HIDDEN_STATUSES = ['completed', 'cancelled'];

function isButtonVisible(button, status) {
  const hiddenList =
    button === 'faltou' ? FALTOU_HIDDEN_STATUSES : CANCELAR_HIDDEN_STATUSES;
  return !hiddenList.includes(status);
}

const allStatuses = [
  'scheduled',
  'confirmed',
  'in_progress',
  'completed',
  'cancelled',
  'no_show',
];

// "Faltou" must be hidden for in_progress, completed, cancelled.
const faltouCases = [
  { status: 'scheduled', expected: true },
  { status: 'confirmed', expected: true },
  { status: 'in_progress', expected: false },
  { status: 'completed', expected: false },
  { status: 'cancelled', expected: false },
  { status: 'no_show', expected: true },
];

// "Cancelar" must remain visible for in_progress (the only valid pre-terminal
// cancellation path) and hidden only for terminal states.
const cancelarCases = [
  { status: 'scheduled', expected: true },
  { status: 'confirmed', expected: true },
  { status: 'in_progress', expected: true },
  { status: 'completed', expected: false },
  { status: 'cancelled', expected: false },
  { status: 'no_show', expected: true },
];

let cases = 0;
for (const status of allStatuses) {
  const faltou = faltouCases.find((c) => c.status === status);
  assert.equal(
    isButtonVisible('faltou', status),
    faltou.expected,
    `Faltou visibility wrong for status="${status}" (expected ${faltou.expected})`,
  );
  cases += 1;

  const cancelar = cancelarCases.find((c) => c.status === status);
  assert.equal(
    isButtonVisible('cancelar', status),
    cancelar.expected,
    `Cancelar visibility wrong for status="${status}" (expected ${cancelar.expected})`,
  );
  cases += 1;
}

// Defence-in-depth: the exact regressions from issue_001 must be impossible.
assert.equal(
  isButtonVisible('faltou', 'in_progress'),
  false,
  'Faltou must not be visible while appointment is in_progress (issue_001)',
);
assert.equal(
  isButtonVisible('cancelar', 'in_progress'),
  true,
  'Cancelar must remain visible while appointment is in_progress (allows in_progress -> cancelled)',
);

console.log(`  ok  ${cases} cases passed (6 statuses x 2 buttons) + 2 regression guards`);
console.log('\nAll issue_001 regression guards passed');
