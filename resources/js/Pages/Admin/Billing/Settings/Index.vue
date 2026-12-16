<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';

const props = defineProps<{
  settings: {
    sandbox: boolean;
    has_api_key: boolean;
    has_webhook_access_token: boolean;
    updated_at: string | null;
    updated_by_user_id: number | null;
  };
}>();

const apiKey = ref('');
const sandbox = ref(props.settings.sandbox);
const webhookAccessToken = ref('');
const saving = ref(false);
const testing = ref(false);
const testResult = ref<{ ok: boolean; message: string } | null>(null);
const saveError = ref<string | null>(null);

const canSave = computed(() => apiKey.value !== '' || webhookAccessToken.value !== '' || sandbox.value !== props.settings.sandbox);

async function save(): Promise<void> {
  saving.value = true;
  saveError.value = null;

  router.put('/admin/billing/settings', {
    api_key: apiKey.value,
    sandbox: sandbox.value,
    webhook_access_token: webhookAccessToken.value,
  }, {
    preserveScroll: true,
    onError: (errors) => {
      saveError.value = Object.values(errors)[0] as string ?? 'Erro ao salvar as configurações.';
    },
    onFinish: () => {
      saving.value = false;
    },
    onSuccess: () => {
      apiKey.value = '';
      webhookAccessToken.value = '';
    },
  });
}

async function testConnection(): Promise<void> {
  testing.value = true;
  testResult.value = null;

  try {
    const response = await fetch('/admin/billing/settings/test-connection', {
      method: 'POST',
      headers: {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
      },
    });

    const data = await response.json();
    testResult.value = { ok: Boolean(data.ok), message: String(data.message) };
  } catch (e) {
    testResult.value = { ok: false, message: 'Erro de rede ao testar a conexão.' };
  } finally {
    testing.value = false;
  }
}
</script>

<template>
  <AdminLayout title="Admin Console — Configurações Asaas">
    <Head title="Configurações Asaas" />

    <div class="space-y-6 max-w-2xl">
      <div>
        <h2 class="text-2xl font-bold text-text dark:text-white">Configurações Asaas</h2>
        <p class="text-muted text-sm mt-1">
          Credenciais usadas para chamadas à API Asaas e validação de webhooks.
        </p>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6 space-y-6">
        <div class="space-y-2">
          <label class="block text-sm font-medium text-text dark:text-white">
            Modo Sandbox
          </label>
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input
              v-model="sandbox"
              type="checkbox"
              class="rounded border-border text-primary focus:ring-primary"
            />
            <span class="text-sm text-muted">
              {{ sandbox ? 'Sandbox (ambiente de testes)' : 'Produção (cobranças reais)' }}
            </span>
          </label>
        </div>

        <div class="space-y-2">
          <label class="block text-sm font-medium text-text dark:text-white">
            API Key
          </label>
          <Input
            v-model="apiKey"
            type="password"
            :placeholder="settings.has_api_key ? '••••••••  (deixe em branco para manter)' : '$aact_...'"
            autocomplete="off"
          />
          <p class="text-xs text-muted">
            Fornecida pelo painel Asaas em Integrações → API Key.
          </p>
        </div>

        <div class="space-y-2">
          <label class="block text-sm font-medium text-text dark:text-white">
            Webhook Access Token
          </label>
          <Input
            v-model="webhookAccessToken"
            type="password"
            :placeholder="settings.has_webhook_access_token ? '••••••••  (deixe em branco para manter)' : 'wh_...'"
            autocomplete="off"
          />
          <p class="text-xs text-muted">
            O cabeçalho <code class="text-xs">asaas-access-token</code> enviado pela Asaas em todo webhook. Deve bater com o valor configurado no painel Asaas.
          </p>
        </div>

        <div v-if="saveError" class="rounded-lg bg-red-50 dark:bg-red-900/20 p-3 text-sm text-red-700 dark:text-red-300">
          {{ saveError }}
        </div>

        <div class="flex items-center gap-3 pt-2">
          <Button
            :disabled="!canSave || saving"
            :loading="saving"
            @click="save"
          >
            Salvar
          </Button>
          <Button
            variant="outline"
            :loading="testing"
            @click="testConnection"
          >
            Testar conexão
          </Button>
        </div>

        <div
          v-if="testResult"
          class="rounded-lg p-3 text-sm"
          :class="testResult.ok ? 'bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300' : 'bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300'"
        >
          <strong>{{ testResult.ok ? 'Conexão OK' : 'Falha na conexão' }}:</strong> {{ testResult.message }}
        </div>
      </div>

      <div class="bg-secondary/30 rounded-2xl p-4 text-xs text-muted space-y-1">
        <p>
          <strong>Última atualização:</strong>
          {{ settings.updated_at ?? '—' }}
        </p>
        <p v-if="settings.has_api_key || settings.has_webhook_access_token">
          As credenciais são armazenadas criptografadas no banco. O log de auditoria registra cada alteração em <code class="text-xs">billing_settings.updated</code>.
        </p>
        <p v-else>
          Nenhuma credencial configurada — o sistema usará o fallback do <code class="text-xs">.env</code> se presente.
        </p>
      </div>
    </div>
  </AdminLayout>
</template>
