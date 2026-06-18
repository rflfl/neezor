<script setup lang="ts">
import { usePage, router } from '@inertiajs/vue3';
import { PhWarning } from '@phosphor-icons/vue';

const page = usePage<{
  impersonation: null | {
    actor_id: number;
    actor_name: string;
    target_user_id: number;
    target_user_name: string;
    target_user_email: string;
    organization_id: number;
    organization_name: string;
    reason: string;
    started_at: string;
  };
}>();

function exitImpersonation() {
  router.post('/admin/impersonation/exit');
}
</script>

<template>
  <div
    v-if="page.props.impersonation"
    role="alert"
    aria-live="assertive"
    class="relative z-50 w-full bg-amber-500 dark:bg-amber-600 text-amber-950 dark:text-amber-50"
  >
    <div class="max-w-full mx-auto px-4 py-2 flex items-center justify-between gap-4 text-sm">
      <div class="flex items-center gap-2 min-w-0">
        <PhWarning class="w-4 h-4 shrink-0" />
        <span class="truncate">
          Você está impersonando
          <strong>{{ page.props.impersonation.target_user_name }}</strong>
          (<span class="font-mono text-xs">{{ page.props.impersonation.target_user_email }}</span>)
          em <strong>{{ page.props.impersonation.organization_name }}</strong>.
          Motivo: <em>{{ page.props.impersonation.reason }}</em>
        </span>
      </div>
      <button
        type="button"
        class="shrink-0 px-3 py-1 rounded-md bg-amber-700 hover:bg-amber-800 text-white text-xs font-bold transition-colors"
        @click="exitImpersonation"
      >
        Sair da impersonação
      </button>
    </div>
  </div>
</template>
