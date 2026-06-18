<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import ImpersonationModal from '@/Components/Admin/ImpersonationModal.vue';
import { PhUser, PhArrowLeft } from '@phosphor-icons/vue';

const props = defineProps<{
  user: {
    id: number;
    name: string;
    email: string;
    is_super_admin: boolean;
    created_at: string;
    updated_at: string;
    organizations: Array<{
      id: number;
      name: string;
      slug: string;
      pivot: { role: string };
    }>;
  };
  recent_activity: Array<{
    id: number;
    action: string;
    actor: { id: number; name: string } | null;
    created_at: string;
    metadata: Record<string, unknown>;
  }>;
}>();

const loading = ref(false);

const page = usePage<{
  auth: { user: { id: number; name: string; email: string; is_super_admin: boolean } | null };
}>();

const isSelf = page.props.auth.user?.id === props.user.id;
const showImpersonateModal = ref(false);

async function handleForcePasswordReset() {
  if (!confirm(`Send a password reset email to ${props.user.email}?`)) return;
  loading.value = true;
  try {
    await router.post(`/api/admin/users/${props.user.id}/force-password-reset`, {}, {
      onSuccess: () => {
        alert('Password reset link sent successfully.');
      },
      onError: (errors) => {
        const messages = Object.values(errors).join(', ');
        alert(`Error: ${messages}`);
      },
    });
  } finally {
    loading.value = false;
  }
}

const roleBadge = (role: string) => {
  const map: Record<string, string> = {
    admin: 'bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-400',
    attendant: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
  };
  return map[role] ?? 'bg-zinc-100 text-zinc-700';
};

const formatDate = (date: string | null) =>
  date ? new Date(date).toLocaleDateString() : '—';
</script>

<template>
  <AdminLayout :title="`Admin Console — ${user.name}`">
    <Head :title="user.name" />

    <div class="space-y-6">
      <Link href="/admin/users" class="inline-flex items-center gap-2 text-sm text-muted hover:text-primary transition-colors">
        <PhArrowLeft class="w-4 h-4" />
        Back to Users
      </Link>

      <div class="flex items-start justify-between">
        <div class="flex items-center gap-4">
          <div class="w-14 h-14 rounded-xl bg-primary/10 flex items-center justify-center">
            <PhUser class="w-7 h-7 text-primary" />
          </div>
          <div>
            <h2 class="text-2xl font-bold text-text dark:text-white">{{ user.name }}</h2>
            <p class="text-muted text-sm">{{ user.email }} · Joined {{ formatDate(user.created_at) }}</p>
          </div>
        </div>
        <div class="flex gap-2 flex-wrap">
          <Button
            v-if="!user.is_super_admin && !isSelf"
            variant="secondary"
            size="sm"
            @click="showImpersonateModal = true"
          >
            Impersonate
          </Button>
          <Button
            v-if="user.is_super_admin"
            variant="secondary"
            size="sm"
            disabled
            title="Cannot reset a super-admin password"
          >
            Force Reset Password
          </Button>
          <Button
            v-else
            variant="destructive"
            size="sm"
            :disabled="loading"
            @click="handleForcePasswordReset"
          >
            Force Reset Password
          </Button>
        </div>
      </div>

      <div class="flex gap-3">
        <span
          v-if="user.is_super_admin"
          class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400"
        >
          super-admin
        </span>
        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
          {{ user.created_at ? formatDate(user.created_at) : '—' }}
        </span>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Organizations -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6">
          <h3 class="text-sm font-semibold text-muted uppercase tracking-wider mb-4">Organizations ({{ user.organizations.length }})</h3>
          <div v-if="user.organizations.length > 0" class="space-y-3">
            <div v-for="org in user.organizations" :key="org.id" class="flex items-center justify-between">
              <div>
                <Link :href="`/admin/tenants/${org.id}`" class="text-sm font-medium text-text dark:text-white hover:text-primary transition-colors">
                  {{ org.name }}
                </Link>
                <p class="text-xs text-muted">{{ org.slug }}</p>
              </div>
              <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="roleBadge(org.pivot.role)">
                {{ org.pivot.role }}
              </span>
            </div>
          </div>
          <p v-else class="text-sm text-muted">Not a member of any organization.</p>
        </div>

        <!-- User Info -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6">
          <h3 class="text-sm font-semibold text-muted uppercase tracking-wider mb-4">User Info</h3>
          <div class="space-y-3">
            <div class="flex justify-between text-sm">
              <span class="text-muted">Name</span>
              <span class="font-medium text-text dark:text-white">{{ user.name }}</span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="text-muted">Email</span>
              <span class="font-medium text-text dark:text-white">{{ user.email }}</span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="text-muted">Role</span>
              <span class="font-medium text-text dark:text-white">{{ user.is_super_admin ? 'Super Admin' : 'Tenant User' }}</span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="text-muted">Last Activity</span>
              <span class="font-medium text-text dark:text-white">{{ formatDate(user.updated_at) }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Recent Activity -->
      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6">
        <h3 class="text-sm font-semibold text-muted uppercase tracking-wider mb-4">Recent Activity</h3>
        <div v-if="recent_activity.length > 0" class="space-y-3">
          <div v-for="entry in recent_activity" :key="entry.id" class="flex items-start gap-3 pb-3 border-b border-border/25 last:border-0">
            <div class="flex-1 min-w-0">
              <p class="text-sm text-text dark:text-white">
                <span class="font-medium">{{ entry.actor?.name ?? 'System' }}</span>
                <span class="text-muted"> performed </span>
                <code class="text-xs bg-secondary px-1.5 py-0.5 rounded">{{ entry.action }}</code>
              </p>
              <p v-if="entry.metadata?.reason" class="text-xs text-muted mt-0.5">{{ entry.metadata.reason as string }}</p>
              <p class="text-xs text-muted mt-0.5">{{ formatDate(entry.created_at) }}</p>
            </div>
          </div>
        </div>
        <p v-else class="text-sm text-muted">No recent activity.</p>
      </div>
    </div>

    <ImpersonationModal
      v-model:show="showImpersonateModal"
      :user="{ id: user.id, name: user.name, email: user.email }"
    />
  </AdminLayout>
</template>
