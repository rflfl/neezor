<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { PhShield, PhGauge, PhBuildings, PhUsers, PhCreditCard, PhClipboardText, PhX } from '@phosphor-icons/vue';
import ImpersonationBanner from '@/Components/Admin/ImpersonationBanner.vue';

defineProps({
  title: String,
});

const page = usePage<{
  auth: {
    user: {
      id: number;
      name: string;
      email: string;
      is_super_admin: boolean;
    } | null;
  };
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

const showingSidebar = ref(false);

interface AdminNavItem {
  name: string;
  href: string;
  icon: object;
}

const adminNav: AdminNavItem[] = [
  { name: 'Dashboard', href: '/admin', icon: PhGauge },
  { name: 'Tenants', href: '/admin/tenants', icon: PhBuildings },
  { name: 'Users', href: '/admin/users', icon: PhUsers },
  { name: 'Billing', href: '/admin/billing/plans', icon: PhCreditCard },
  { name: 'Audit Log', href: '/admin/audit-log', icon: PhClipboardText },
];
</script>

<template>
  <div class="min-h-screen bg-surface dark:bg-zinc-950">
    <Head :title="title" />

    <ImpersonationBanner />

    <!-- Mobile sidebar backdrop -->
    <div
      v-if="showingSidebar"
      class="fixed inset-0 z-40 bg-black/50 lg:hidden"
      @click="showingSidebar = false"
    ></div>

    <!-- Sidebar -->
    <aside
      :class="[
        'fixed top-0 left-0 z-50 h-screen w-64 bg-white dark:bg-zinc-900 border-r border-border/50 transform transition-transform duration-300 lg:translate-x-0 flex flex-col',
        showingSidebar ? 'translate-x-0' : '-translate-x-full'
      ]"
    >
      <!-- Admin wordmark -->
      <div class="h-16 flex items-center justify-center border-b border-border/50 shrink-0">
        <Link href="/admin" class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center">
            <PhShield class="w-5 h-5 text-primary" />
          </div>
          <span class="text-xl font-bold tracking-tight text-text dark:text-white">Admin Console</span>
        </Link>
        <button
          @click="showingSidebar = false"
          class="lg:hidden absolute right-4 p-2 text-muted hover:text-text dark:hover:text-white"
        >
          <PhX class="w-5 h-5" />
        </button>
      </div>

      <!-- Admin navigation -->
      <nav class="flex-1 p-4 space-y-1 overflow-y-auto">
        <Link
          v-for="item in adminNav"
          :key="item.name"
          :href="item.href"
          class="flex items-center gap-3 px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
          :class="{ 'bg-primary/10 text-primary': $page.url === item.href }"
        >
          <component :is="item.icon" class="w-5 h-5 group-hover:scale-110 transition-transform" />
          <span class="font-medium">{{ item.name }}</span>
        </Link>
      </nav>
    </aside>

    <!-- Main content -->
    <div class="lg:pl-64">
      <!-- Top bar -->
      <header class="h-16 bg-white dark:bg-zinc-900 border-b border-border/50 flex items-center justify-between px-4 sticky top-0 z-30">
        <div class="flex items-center gap-4">
          <button
            @click="showingSidebar = true"
            class="lg:hidden p-2 text-muted hover:text-text dark:hover:text-white"
          >
            <PhShield class="w-6 h-6" />
          </button>
          <h1 class="text-lg font-semibold text-text dark:text-white">{{ title }}</h1>
        </div>

        <div class="flex items-center gap-3">
          <Link
            v-if="!page.props.impersonation"
            href="/dashboard"
            class="px-3 py-1.5 text-sm font-medium text-muted hover:text-primary transition-colors"
          >
            Back to App
          </Link>
        </div>
      </header>

      <!-- Page content -->
      <main class="p-6">
        <slot />
      </main>
    </div>
  </div>
</template>
