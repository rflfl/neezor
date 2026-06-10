<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import { useFocusTrap } from '@/composables/useFocusTrap';

const props = defineProps<{
  user: {
    id: number;
    name: string;
    email: string;
  };
}>();

const emit = defineEmits<{
  close: [];
}>();

const show = defineModel<boolean>('show', { required: true });

const dialogRef = ref<HTMLElement | null>(null);
useFocusTrap(show, dialogRef, () => handleClose());

const reason = ref('');
const sendByEmail = ref(false);
const loading = ref(false);
const generatedUrl = ref<string | null>(null);
const expiresAt = ref<string | null>(null);
const copied = ref(false);
const error = ref<string | null>(null);

async function handleSubmit() {
  if (reason.value.length < 5) {
    error.value = 'Reason must be at least 5 characters.';
    return;
  }

  loading.value = true;
  error.value = null;

  try {
    const response = await fetch(`/api/admin/users/${props.user.id}/impersonate`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': (window as any).csrfToken },
      body: JSON.stringify({
        reason: reason.value,
        send_by_email: sendByEmail.value,
      }),
    });

    if (!response.ok) {
      const data = await response.json();
      error.value = Object.values(data.errors ?? { reason: [data.message ?? 'Request failed'] }).flat().join(', ');
      return;
    }

    const data = await response.json();
    generatedUrl.value = data.url;
    expiresAt.value = data.expires_at;
  } catch (e) {
    error.value = 'Network error. Please try again.';
  } finally {
    loading.value = false;
  }
}

async function copyUrl() {
  if (!generatedUrl.value) return;
  try {
    await navigator.clipboard.writeText(generatedUrl.value);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 2000);
  } catch {
    error.value = 'Failed to copy to clipboard.';
  }
}

function reset() {
  reason.value = '';
  sendByEmail.value = false;
  generatedUrl.value = null;
  expiresAt.value = null;
  copied.value = false;
  error.value = null;
  loading.value = false;
}

function handleClose() {
  reset();
  show.value = false;
  emit('close');
}
</script>

<template>
  <Teleport to="body">
    <div
      v-if="show"
      class="fixed inset-0 z-50 flex items-center justify-center"
    >
      <div class="fixed inset-0 bg-black/50" @click="handleClose" />
      <div
        ref="dialogRef"
        role="dialog"
        aria-modal="true"
        aria-labelledby="impersonation-modal-title"
        aria-describedby="impersonation-modal-description"
        tabindex="-1"
        class="relative z-50 w-full max-w-lg bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl p-6 mx-4 outline-none"
      >
        <h3 id="impersonation-modal-title" class="text-lg font-semibold text-text dark:text-white mb-2">
          Impersonate {{ user.name }}
        </h3>
        <p id="impersonation-modal-description" class="text-muted text-sm mb-6">
          Generate a magic link to access the application as {{ user.name }} ({{ user.email }}).
        </p>

        <!-- Error -->
        <div
          v-if="error"
          class="mb-4 p-3 bg-danger/10 border border-danger/30 rounded-lg text-sm text-danger"
        >
          {{ error }}
        </div>

        <!-- Form (before URL is generated) -->
        <template v-if="!generatedUrl">
          <div class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-1">
                Reason <span class="text-danger">*</span>
              </label>
              <textarea
                v-model="reason"
                rows="2"
                class="w-full rounded-lg border border-border bg-surface dark:bg-zinc-800 px-3 py-2 text-sm text-text dark:text-white focus:outline-none focus:ring-2 focus:ring-primary"
                placeholder="Why are you impersonating this user?"
              />
              <p class="text-xs text-muted mt-1">
                {{ reason.length }}/250 · Minimum 5 characters
              </p>
            </div>

            <div class="flex items-center gap-3">
              <input
                id="send_by_email"
                v-model="sendByEmail"
                type="checkbox"
                class="rounded border-border text-primary focus:ring-primary"
              />
              <label for="send_by_email" class="text-sm text-text dark:text-white">
                Send link by email
              </label>
            </div>
            <p class="text-xs text-muted -mt-2">
              If checked, the magic link will be sent to your email. Otherwise, copy it below.
            </p>
          </div>

          <div class="flex justify-end gap-3 mt-6">
            <Button variant="outline" @click="handleClose" :disabled="loading">
              Cancel
            </Button>
            <Button @click="handleSubmit" :disabled="loading">
              {{ loading ? 'Generating...' : 'Generate Link' }}
            </Button>
          </div>
        </template>

        <!-- URL display (after generation) -->
        <template v-else>
          <div class="space-y-4">
            <div class="bg-secondary/50 rounded-lg p-3">
              <p class="text-xs text-muted mb-1 font-medium">Magic Link</p>
              <p class="text-sm text-text dark:text-white break-all font-mono">{{ generatedUrl }}</p>
            </div>

            <div class="flex items-center justify-between">
              <p class="text-xs text-muted">
                Expires at {{ expiresAt ? new Date(expiresAt).toLocaleString() : '' }}
              </p>
              <div class="flex gap-2">
                <Button variant="secondary" size="sm" @click="copyUrl">
                  {{ copied ? 'Copied!' : 'Copy' }}
                </Button>
                <Button
                  v-if="!sendByEmail"
                  variant="ghost"
                  size="sm"
                  @click="sendByEmail = true; handleSubmit()"
                  :disabled="loading"
                >
                  {{ loading ? 'Sending...' : 'Send by Email' }}
                </Button>
              </div>
            </div>
          </div>

          <div class="flex justify-end mt-6">
            <Button variant="outline" @click="handleClose">
              Done
            </Button>
          </div>
        </template>
      </div>
    </div>
  </Teleport>
</template>
