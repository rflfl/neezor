<script setup lang="ts">
/**
 * AppointmentCard
 * ----------------------------------------------------------------------------
 * Shared appointment card used by the agenda day view. Renders two variants
 * from the same data, gated by a single `isCompact: boolean` prop:
 *
 *   - chip variant   (isCompact = true)  : mobile-friendly single flex row
 *                                          (Time + Customer + Service + Professional + Status badge).
 *                                          Whole card is clickable to open the detail modal.
 *   - full variant   (isCompact = false) : tablet/desktop detail card with
 *                                          time column, full details, status action buttons,
 *                                          edit/delete icons and the launch button.
 *
 * Source of the original inline markup: resources/js/Pages/Appointments.vue (the
 * full variant). Status color and label maps were lifted from Appointments.vue
 * statusColors / statusLabels (lines 38-54 in the original) so the component
 * renders identically without any caller change.
 *
 * Manual visual checklist (no Vitest in this codebase — visual review only):
 *
 *   Chip variant (isCompact = true) — verify on a 375px viewport:
 *     [ ] Time (HH:MM) on the left in teal-600
 *     [ ] Customer name in semibold, truncates with ellipsis
 *     [ ] Service name + professional name in muted text, truncates
 *     [ ] Status badge on the right (color matches statusColors map)
 *     [ ] Session badge "N/M" with teal-600 accent when series_id + session_number are present (smaller text-xs in chip)
 *     [ ] Red conflict badge with PhWarningCircle icon when has_conflict is true on a series appointment
 *     [ ] Amber "Fora do horário" badge with PhWarningCircle icon when outside_availability is
 *         true, on ANY appointment (not restricted to series, unlike the conflict badge)
 *     [ ] Tapping the conflict badge opens the edit modal with the date field focused
 *     [ ] Tapping the outside-availability badge opens the edit modal too
 *     [ ] Tapping the whole card emits `click` (parent opens detail modal)
 *     [ ] No status action buttons visible in the chip
 *
 *   Full variant (isCompact = false) — verify on a 1024px viewport:
 *     [ ] Tab to the full card body — focus ring is visible and Enter/Space opens the detail modal
 *     [ ] w-16 time column with HH:MM in teal-600 and HH:MM (ends_at) in muted
 *     [ ] Customer name as h3, service name as muted paragraph
 *     [ ] Professional name with PhUser icon, formatted price with PhCurrencyCircleDollar icon
 *     [ ] Status badge in the top-right cluster
 *     [ ] Session badge "N/M" with teal-600 accent when series_id + session_number are present (normal text in full)
 *     [ ] Red conflict badge with PhWarningCircle icon when has_conflict is true on a series appointment
 *     [ ] Amber "Fora do horário" badge with PhWarningCircle icon when outside_availability is
 *         true, on ANY appointment (not restricted to series, unlike the conflict badge)
 *     [ ] Tapping the conflict badge opens the edit modal with the date field focused
 *     [ ] Tapping the outside-availability badge opens the edit modal too
 *     [ ] "Lançamento gerado" pill when status=completed AND dailyServiceEntry present
 *     [ ] PhPencil and PhTrash icon buttons in the top-right cluster
 *     [ ] Status action row (Confirmar / Iniciar / Finalizar / Faltou / Cancelar / Finalizar e Cobrar)
 *         renders the right buttons per status without re-emitting `click`
 *         ("Faltou" is hidden for in_progress/completed/cancelled; "Cancelar" is hidden
 *         for completed/cancelled only)
 *
 *   Both variants × all 6 statuses (scheduled, confirmed, in_progress, completed, cancelled, no_show)
 *   = 12 combinations to spot-check.
 *   Plus session-number badge visibility (4 positions: 1/N, 2/N, 3/N, 4/N) and conflict badge on/off.
 */
import { computed } from 'vue';
import {
  PhUser,
  PhCurrencyCircleDollar,
  PhCheckCircle,
  PhPencil,
  PhTrash,
  PhWarningCircle,
} from '@phosphor-icons/vue';
import type { Appointment } from '@/types/appointment';

const props = defineProps<{
  appointment: Appointment;
  isCompact: boolean;
  loading?: boolean;
}>();

const emit = defineEmits<{
  'status-change': [newStatus: string];
  'edit': [appointment: Appointment];
  'delete': [appointment: Appointment];
  'click': [appointment: Appointment];
  'launch': [appointment: Appointment];
  'finalize': [appointment: Appointment];
}>();

const statusColors: Record<string, string> = {
  scheduled: 'bg-blue-600/10 text-blue-600',
  confirmed: 'bg-teal-600/10 text-teal-600',
  in_progress: 'bg-yellow-600/10 text-yellow-600',
  completed: 'bg-green-600/10 text-green-600',
  cancelled: 'bg-red-600/10 text-red-600',
  no_show: 'bg-gray-600/10 text-gray-600',
};

const statusLabels: Record<string, string> = {
  scheduled: 'Agendado',
  confirmed: 'Confirmado',
  in_progress: 'Em Andamento',
  completed: 'Finalizado',
  cancelled: 'Cancelado',
  no_show: 'Faltou',
};

function getStatusClass(status: string): string {
  return statusColors[status] || 'bg-gray-600/10 text-gray-600';
}

function getStatusLabel(status: string): string {
  return statusLabels[status] || status;
}

const isSeriesAppointment = computed(
  () => props.appointment.series_id != null,
);

const sessionBadge = computed(() => {
  const sn = props.appointment.session_number;
  const total = props.appointment.sessions_total;
  if (sn == null || total == null) return null;
  return { current: sn, total };
});

const hasConflict = computed(
  () => isSeriesAppointment.value && props.appointment.has_conflict === true,
);

// Unlike hasConflict, this is NOT restricted to series appointments — it applies to any
// appointment that falls outside business hours or a professional's availability.
const outsideAvailability = computed(
  () => props.appointment.outside_availability === true,
);

const sessionAriaLabel = computed(() => {
  const sb = sessionBadge.value;
  if (!sb) return undefined;
  return `Sessão ${sb.current} de ${sb.total}`;
});

function formatPrice(price: number | string): string {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(price));
}

function formatStart(apt: Appointment): string {
  return apt.starts_at ? apt.starts_at.substring(0, 5) : '';
}

function formatEnd(apt: Appointment): string {
  return apt.ends_at ? apt.ends_at.substring(0, 5) : '';
}

function launchTooltip(apt: Appointment): string {
  const entry = apt.dailyServiceEntry;
  if (!entry) {
    return 'Lançamento gerado';
  }
  const amount = formatPrice(entry.gross_amount);
  const method = entry.payment_method ? ` (${entry.payment_method.toUpperCase()})` : '';
  return `Lançamento gerado — ${amount}${method}`;
}

function onCardClick(apt: Appointment): void {
  emit('click', apt);
}

function onStatusChange(event: Event, newStatus: string): void {
  event.stopPropagation();
  emit('status-change', newStatus);
}

function onEdit(event: Event, apt: Appointment): void {
  event.stopPropagation();
  emit('edit', apt);
}

function onDelete(event: Event, apt: Appointment): void {
  event.stopPropagation();
  emit('delete', apt);
}

function onLaunch(event: Event, apt: Appointment): void {
  event.stopPropagation();
  emit('launch', apt);
}

function onFinalize(event: Event, apt: Appointment): void {
  event.stopPropagation();
  emit('finalize', apt);
}
</script>

<template>
  <!-- Chip variant: mobile, tap-to-open -->
  <div
    v-if="isCompact"
    role="button"
    tabindex="0"
    :aria-label="`Abrir detalhes de ${appointment.customer?.name}`"
    class="w-full bg-white dark:bg-zinc-900 rounded-xl px-3 py-2 border border-border/50 flex items-center gap-2 text-left hover:border-teal-600 active:scale-[0.99] transition-all cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600/30"
    @click="onCardClick(appointment)"
    @keydown.enter.self.prevent="onCardClick(appointment)"
    @keydown.space.self.prevent="onCardClick(appointment)"
  >
    <div class="text-base font-bold text-teal-600 shrink-0 tabular-nums">
      {{ formatStart(appointment) }}
    </div>
    <div class="flex-1 min-w-0">
      <div class="font-semibold text-text dark:text-white truncate text-sm">
        {{ appointment.customer?.name }}
      </div>
      <div class="text-xs text-muted truncate">
        {{ appointment.service?.name }} · {{ appointment.professional?.name }}
      </div>
    </div>
    <div class="flex items-center gap-1 shrink-0">
      <span
        v-if="sessionBadge"
        data-testid="session-badge-chip"
        :aria-label="sessionAriaLabel"
        class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[10px] font-medium bg-teal-600/10 text-teal-600 tabular-nums"
      >
        {{ sessionBadge.current }}/{{ sessionBadge.total }}
      </span>
      <button
        v-if="hasConflict"
        type="button"
        data-testid="conflict-badge-chip"
        aria-live="polite"
        :aria-label="`Reagendar ${appointment.customer?.name} (conflito)`"
        @click.stop="onEdit($event, appointment)"
        class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full text-[10px] font-medium bg-red-600/10 text-red-600 cursor-pointer hover:bg-red-600/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600/30"
      >
        <PhWarningCircle class="w-3 h-3" weight="fill" />
        Conflito
      </button>
      <button
        v-if="outsideAvailability"
        type="button"
        data-testid="outside-availability-badge-chip"
        aria-live="polite"
        :aria-label="`Fora do horário disponível — ${appointment.customer?.name}`"
        @click.stop="onEdit($event, appointment)"
        class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full text-[10px] font-medium bg-warning/10 text-warning cursor-pointer hover:bg-warning/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-warning/30"
      >
        <PhWarningCircle class="w-3 h-3" />
        Fora do horário
      </button>
      <span
        :class="getStatusClass(appointment.status)"
        class="px-2 py-1 rounded-full text-xs font-medium"
      >
        {{ getStatusLabel(appointment.status) }}
      </span>
    </div>
  </div>

  <!-- Full variant: tablet/desktop, inline actions -->
  <div
    v-else
    tabindex="0"
    role="button"
    :aria-label="`Abrir detalhes de ${appointment.customer?.name}`"
    class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-600/30 cursor-pointer"
    @click="onCardClick(appointment)"
    @keydown.enter.self.prevent="onCardClick(appointment)"
    @keydown.space.self.prevent="onCardClick(appointment)"
  >
    <div class="flex items-start justify-between">
      <div class="flex items-start gap-4">
        <div class="w-16 text-center">
          <div class="text-2xl font-bold text-teal-600">{{ formatStart(appointment) }}</div>
          <div class="text-xs text-muted">{{ formatEnd(appointment) }}</div>
        </div>
        <div>
          <h3 class="font-semibold text-text dark:text-white">{{ appointment.customer?.name }}</h3>
          <p class="text-sm text-muted">{{ appointment.service?.name }}</p>
          <div class="flex items-center gap-2 mt-1 text-xs text-muted">
            <span class="flex items-center gap-1">
              <PhUser class="w-3 h-3" />
              {{ appointment.professional?.name }}
            </span>
            <span class="flex items-center gap-1">
              <PhCurrencyCircleDollar class="w-3 h-3" />
              {{ formatPrice(appointment.service_price) }}
            </span>
          </div>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <span
          v-if="sessionBadge"
          data-testid="session-badge-full"
          :aria-label="sessionAriaLabel"
          class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-teal-600/10 text-teal-600 tabular-nums"
        >
          {{ sessionBadge.current }}/{{ sessionBadge.total }}
        </span>
        <button
          v-if="hasConflict"
          type="button"
          data-testid="conflict-badge-full"
          aria-live="polite"
          :aria-label="`Reagendar ${appointment.customer?.name} (conflito)`"
          @click.stop="onEdit($event, appointment)"
          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-red-600/10 text-red-600 cursor-pointer hover:bg-red-600/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600/30"
        >
          <PhWarningCircle class="w-3 h-3" weight="fill" />
          Conflito
        </button>
        <button
          v-if="outsideAvailability"
          type="button"
          data-testid="outside-availability-badge-full"
          aria-live="polite"
          :aria-label="`Fora do horário disponível — ${appointment.customer?.name}`"
          @click.stop="onEdit($event, appointment)"
          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-warning/10 text-warning cursor-pointer hover:bg-warning/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-warning/30"
        >
          <PhWarningCircle class="w-3 h-3" />
          Fora do horário
        </button>
        <span
          :class="getStatusClass(appointment.status)"
          class="px-2 py-1 rounded-full text-xs font-medium"
        >
          {{ getStatusLabel(appointment.status) }}
        </span>
        <button
          v-if="appointment.status === 'completed' && appointment.dailyServiceEntry"
          type="button"
          @click="onLaunch($event, appointment)"
          class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium bg-green-600/10 text-green-600 hover:bg-green-600/20"
          :title="launchTooltip(appointment)"
        >
          <PhCheckCircle class="w-3 h-3" />
          Lançamento gerado
        </button>
        <button
          type="button"
          @click="onEdit($event, appointment)"
          class="p-2 text-muted hover:text-teal-600 transition-colors"
        >
          <PhPencil class="w-4 h-4" />
        </button>
        <button
          type="button"
          @click="onDelete($event, appointment)"
          :disabled="loading"
          class="p-2 text-muted hover:text-red-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
        >
          <PhTrash class="w-4 h-4" />
        </button>
      </div>
    </div>

    <!-- Status Actions -->
    <div class="flex flex-wrap gap-2 mt-4 pt-4 border-t border-border/50">
      <button
        v-if="appointment.status === 'scheduled'"
        type="button"
        @click="onStatusChange($event, 'confirmed')"
        class="px-3 py-1 text-xs bg-teal-600/10 text-teal-600 rounded-lg hover:bg-teal-600/20"
      >
        Confirmar
      </button>
      <button
        v-if="appointment.status === 'confirmed'"
        type="button"
        @click="onStatusChange($event, 'in_progress')"
        class="px-3 py-1 text-xs bg-yellow-600/10 text-yellow-600 rounded-lg hover:bg-yellow-600/20"
      >
        Iniciar
      </button>
      <button
        v-if="appointment.status === 'in_progress'"
        type="button"
        @click="onStatusChange($event, 'completed')"
        class="px-3 py-1 text-xs bg-green-600/10 text-green-600 rounded-lg hover:bg-green-600/20"
      >
        Finalizar
      </button>
      <button
        v-if="!['in_progress', 'completed', 'cancelled'].includes(appointment.status)"
        type="button"
        @click="onStatusChange($event, 'no_show')"
        class="px-3 py-1 text-xs bg-gray-600/10 text-gray-600 rounded-lg hover:bg-gray-600/20"
      >
        Faltou
      </button>
      <button
        v-if="!['completed', 'cancelled'].includes(appointment.status)"
        type="button"
        @click="onStatusChange($event, 'cancelled')"
        class="px-3 py-1 text-xs bg-red-600/10 text-red-600 rounded-lg hover:bg-red-600/20"
      >
        Cancelar
      </button>
      <button
        v-if="appointment.status === 'completed' && !appointment.dailyServiceEntry && (appointment.session_number == null || appointment.session_number === 1)"
        type="button"
        @click="onFinalize($event, appointment)"
        class="px-3 py-1 text-xs bg-teal-600/10 text-teal-600 rounded-lg hover:bg-teal-600/20 inline-flex items-center gap-1"
      >
        <PhCurrencyCircleDollar class="w-3 h-3" />
        Finalizar e Cobrar
      </button>
    </div>
  </div>
</template>
