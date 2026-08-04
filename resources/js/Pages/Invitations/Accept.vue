<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { PhUser, PhLock, PhEye, PhEyeSlash, PhCheckCircle, PhWarningCircle } from '@phosphor-icons/vue';
import { reactive, ref } from 'vue';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useApi } from '@/composables/useApi';

const props = defineProps<{
  token: string;
  organization: { name: string };
  email: string;
  role: 'admin' | 'attendant';
  email_has_account: boolean;
  viewer_matches: boolean;
}>();

const api = useApi();

const roleLabels: Record<string, string> = {
  admin: 'Administrador',
  attendant: 'Atendente',
};

const form = reactive({
  name: '',
  password: '',
  password_confirmation: '',
});

const errors = reactive<Record<string, string[]>>({});
const genericError = ref('');
const submitting = ref(false);
const showPassword = ref(false);
const showConfirmPassword = ref(false);

function clearErrors() {
  Object.keys(errors).forEach((key) => delete errors[key]);
  genericError.value = '';
}

async function acceptInvitation(payload?: Record<string, string>) {
  clearErrors();
  submitting.value = true;
  try {
    await api.post(`/invitations/${props.token}/accept`, payload);
    // Full reload (not Inertia SPA navigation) so the freshly-created session/tenant
    // is picked up cleanly by shared props on the next request.
    window.location.href = '/dashboard';
  } catch (e: any) {
    if (e.response?.status === 422 && e.response.data?.errors) {
      Object.assign(errors, e.response.data.errors);
    } else {
      genericError.value = e.response?.data?.message ?? 'Não foi possível aceitar o convite. Tente novamente.';
    }
  } finally {
    submitting.value = false;
  }
}

const submitNewAccount = () => acceptInvitation({
  name: form.name,
  password: form.password,
  password_confirmation: form.password_confirmation,
});

const submitAccept = () => acceptInvitation();
</script>

<template>
  <Head title="Convite" />

  <AuthenticationCard>
    <template #logo>
      <AuthenticationCardLogo />
    </template>

    <div class="text-center mb-6">
      <p class="text-sm text-muted">Convite para</p>
      <h1 class="text-xl font-bold text-text dark:text-white">{{ organization.name }}</h1>
      <p class="mt-2 text-sm text-muted">
        Você foi convidado(a) como
        <span class="font-semibold text-text dark:text-white">{{ roleLabels[role] ?? role }}</span>
      </p>
    </div>

    <!-- State 1: nobody has an account with this e-mail yet -->
    <form v-if="!email_has_account" @submit.prevent="submitNewAccount" class="space-y-5">
      <div>
        <label class="block text-sm font-medium text-text dark:text-white mb-2">Email</label>
        <input
          type="email"
          :value="email"
          disabled
          class="w-full px-4 py-3 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl text-muted outline-none cursor-not-allowed"
        />
      </div>

      <div>
        <label class="block text-sm font-medium text-text dark:text-white mb-2">Nome</label>
        <div class="relative">
          <div class="absolute left-3 top-1/2 -translate-y-1/2 text-muted">
            <PhUser class="w-5 h-5" />
          </div>
          <input
            id="name"
            v-model="form.name"
            type="text"
            placeholder="Seu nome completo"
            class="w-full pl-10 pr-4 py-3 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all outline-none"
            required
            autofocus
            autocomplete="name"
          />
        </div>
        <InputError class="mt-2" :message="errors.name?.[0]" />
      </div>

      <div>
        <label class="block text-sm font-medium text-text dark:text-white mb-2">Senha</label>
        <div class="relative">
          <div class="absolute left-3 top-1/2 -translate-y-1/2 text-muted">
            <PhLock class="w-5 h-5" />
          </div>
          <input
            id="password"
            v-model="form.password"
            :type="showPassword ? 'text' : 'password'"
            placeholder="••••••••"
            class="w-full pl-10 pr-12 py-3 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all outline-none"
            required
            autocomplete="new-password"
          />
          <button
            type="button"
            @click="showPassword = !showPassword"
            class="absolute right-3 top-1/2 -translate-y-1/2 text-muted hover:text-primary transition-colors"
          >
            <PhEye v-if="!showPassword" class="w-5 h-5" />
            <PhEyeSlash v-else class="w-5 h-5" />
          </button>
        </div>
        <InputError class="mt-2" :message="errors.password?.[0]" />
      </div>

      <div>
        <label class="block text-sm font-medium text-text dark:text-white mb-2">Confirmar Senha</label>
        <div class="relative">
          <div class="absolute left-3 top-1/2 -translate-y-1/2 text-muted">
            <PhLock class="w-5 h-5" />
          </div>
          <input
            id="password_confirmation"
            v-model="form.password_confirmation"
            :type="showConfirmPassword ? 'text' : 'password'"
            placeholder="••••••••"
            class="w-full pl-10 pr-12 py-3 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-primary focus:ring-2 focus:ring-primary/20 transition-all outline-none"
            required
            autocomplete="new-password"
          />
          <button
            type="button"
            @click="showConfirmPassword = !showConfirmPassword"
            class="absolute right-3 top-1/2 -translate-y-1/2 text-muted hover:text-primary transition-colors"
          >
            <PhEye v-if="!showConfirmPassword" class="w-5 h-5" />
            <PhEyeSlash v-else class="w-5 h-5" />
          </button>
        </div>
        <InputError class="mt-2" :message="errors.password_confirmation?.[0]" />
      </div>

      <InputError v-if="genericError" class="text-center" :message="genericError" />

      <PrimaryButton
        type="submit"
        class="w-full justify-center"
        :class="{ 'opacity-50': submitting }"
        :disabled="submitting"
      >
        Criar conta e aceitar convite
      </PrimaryButton>
    </form>

    <!-- State 2: already logged in as the invited e-mail -->
    <div v-else-if="viewer_matches" class="space-y-5">
      <div class="flex items-start gap-3 p-4 rounded-xl bg-success/10 border border-success/20">
        <PhCheckCircle class="w-6 h-6 text-success shrink-0" />
        <p class="text-sm text-text dark:text-white">
          Você está conectado(a) como <strong>{{ email }}</strong>. Confirme abaixo para entrar em
          <strong>{{ organization.name }}</strong> como {{ roleLabels[role] ?? role }}.
        </p>
      </div>

      <InputError v-if="genericError" class="text-center" :message="genericError" />

      <PrimaryButton
        type="button"
        class="w-full justify-center"
        :class="{ 'opacity-50': submitting }"
        :disabled="submitting"
        @click="submitAccept"
      >
        Aceitar convite
      </PrimaryButton>
    </div>

    <!-- State 3: e-mail already has an account, but the visitor isn't logged in as it -->
    <div v-else class="space-y-5">
      <div class="flex items-start gap-3 p-4 rounded-xl bg-warning/10 border border-warning/20">
        <PhWarningCircle class="w-6 h-6 text-warning shrink-0" />
        <p class="text-sm text-text dark:text-white">
          O e-mail <strong>{{ email }}</strong> já possui uma conta. Entre com ela para poder aceitar este convite.
        </p>
      </div>

      <InputError v-if="genericError" class="text-center" :message="genericError" />

      <Link
        href="/login"
        class="w-full inline-flex items-center justify-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:bg-gray-700 active:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150"
      >
        Fazer login
      </Link>
    </div>
  </AuthenticationCard>
</template>
