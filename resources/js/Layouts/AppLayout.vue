<script setup lang="ts">
import { ref, watch, onMounted } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhSignOut, PhList, PhX, PhBell, PhCaretDown, PhShield, PhCopy, PhCheck, PhGlobe } from '@phosphor-icons/vue';
import AppReconsentBanner from '@/Components/AppReconsentBanner.vue';
import CashRegisterStatusBanner from '@/Components/CashRegisterStatusBanner.vue';
import CashRegisterStaleCleanupBanner from '@/Components/CashRegisterStaleCleanupBanner.vue';
import ImpersonationBanner from '@/Components/Admin/ImpersonationBanner.vue';
import { useNavigation, type NavGroup, type NavItem } from '@/composables/useNavigation';
import { refresh } from '@/composables/useCashRegisterStatus';

defineProps({
  title: String,
});

type OrganizationShared = {
  id: number;
  name: string;
  slug: string;
  subdomain_url: string | null;
} | null;

const page = usePage<{
  auth: {
    user: {
      id: number;
      name: string;
      email: string;
      needs_reconsent: boolean;
      reconsent_deadline: string | null;
      role: 'admin' | 'attendant';
      organization_id: number;
      is_super_admin: boolean;
    } | null;
    organization: OrganizationShared;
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
const copied = ref(false);
const { groups } = useNavigation();

const organization = page.props.auth.organization;
const subdomainUrl = organization?.subdomain_url ?? null;

const copySubdomain = async () => {
  if (!subdomainUrl) return;

  try {
    await navigator.clipboard.writeText(subdomainUrl);
    copied.value = true;
    setTimeout(() => {
      copied.value = false;
    }, 2000);
  } catch {
    const input = document.createElement('input');
    input.value = subdomainUrl;
    document.body.appendChild(input);
    input.select();
    document.execCommand('copy');
    document.body.removeChild(input);
    copied.value = true;
    setTimeout(() => {
      copied.value = false;
    }, 2000);
  }
};

const groupKey = (label: string | null) => label ?? '__root__';

const openGroups = ref<Record<string, boolean>>(
  groups.reduce<Record<string, boolean>>((acc, group) => {
    acc[groupKey(group.label)] = group.defaultOpen;
    return acc;
  }, {}),
);

const openSubmenus = ref<Record<string, boolean>>({});

const isGroupOpen = (group: NavGroup): boolean =>
  openGroups.value[groupKey(group.label)] ?? group.defaultOpen;

const toggleGroup = (group: NavGroup) => {
  openGroups.value[groupKey(group.label)] = !isGroupOpen(group);
};

const isSubmenuOpen = (name: string): boolean => openSubmenus.value[name] ?? false;

const toggleSubmenu = (name: string) => {
  openSubmenus.value[name] = !isSubmenuOpen(name);
};

const itemMatches = (item: NavItem, url: string): boolean => {
  if (url.startsWith(item.href)) return true;
  if (item.children) return item.children.some((child) => url.startsWith(child.href));
  return false;
};

const findGroupForUrl = (url: string): NavGroup | null =>
  groups.find((group) => group.items.some((item) => itemMatches(item, url))) ?? null;

const findSubmenuForUrl = (url: string): string | null => {
  for (const group of groups) {
    for (const item of group.items) {
      if (item.children?.some((child) => url.startsWith(child.href))) {
        return item.name;
      }
    }
  }
  return null;
};

const syncActiveExpansion = () => {
  const url = page.url;
  const activeGroup = findGroupForUrl(url);
  if (activeGroup?.label) {
    openGroups.value[groupKey(activeGroup.label)] = true;
  }
  const activeSubmenu = findSubmenuForUrl(url);
  if (activeSubmenu) {
    openSubmenus.value[activeSubmenu] = true;
  }
};

syncActiveExpansion();

watch(() => page.url, syncActiveExpansion);

onMounted(() => {
  refresh();
});

const logout = () => {
  router.post(route('logout'));
};
</script>

<template>
  <div class="min-h-screen bg-surface dark:bg-zinc-950">
    <Head :title="title" />

    <AppReconsentBanner
      v-if="page.props.auth.user"
      :needs_reconsent="page.props.auth.user.needs_reconsent"
      :reconsent_deadline="page.props.auth.user.reconsent_deadline"
    />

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
      <!-- Logo -->
      <div class="h-16 flex items-center justify-center border-b border-border/50 shrink-0">
        <Link href="/dashboard" class="flex items-center gap-3">
          <img src="/images/neezor.svg" alt="Neezor" class="h-10 w-auto" />
          <span class="text-xl font-bold tracking-tight text-text dark:text-white">Neezor</span>
        </Link>
        <button
          @click="showingSidebar = false"
          class="lg:hidden absolute right-4 p-2 text-muted hover:text-text dark:hover:text-white"
        >
          <PhX class="w-5 h-5" />
        </button>
      </div>

      <!-- Navigation -->
      <nav class="flex-1 p-4 space-y-6 overflow-y-auto">
        <div v-for="group in groups" :key="group.label ?? 'root'">
          <button
            v-if="group.label"
            @click="toggleGroup(group)"
            class="hidden lg:flex w-full items-center justify-between px-4 py-2 text-xs font-semibold uppercase tracking-wider text-muted hover:text-text dark:hover:text-white transition-colors"
          >
            <span>{{ group.label }}</span>
            <PhCaretDown
              class="w-3.5 h-3.5 transition-transform"
              :class="{ 'rotate-180': isGroupOpen(group) }"
            />
          </button>

          <div
            v-show="!group.label || isGroupOpen(group)"
            class="space-y-1"
          >
            <template v-for="item in group.items" :key="item.name">
              <!-- Item with submenu (e.g. Caixa) -->
              <template v-if="item.children && item.children.length">
                <div class="hidden lg:block">
                  <button
                    @click="toggleSubmenu(item.name)"
                    class="w-full flex items-center justify-between px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
                    :class="{ 'bg-primary/10 text-primary': $page.url.startsWith(item.href) }"
                  >
                    <div class="flex items-center gap-3">
                      <component :is="item.icon" class="w-5 h-5 group-hover:scale-110 transition-transform" />
                      <span class="font-medium">{{ item.name }}</span>
                    </div>
                    <PhCaretDown
                      class="w-4 h-4 transition-transform"
                      :class="{ 'rotate-180': isSubmenuOpen(item.name) }"
                    />
                  </button>

                  <div v-if="isSubmenuOpen(item.name)" class="ml-4 mt-1 space-y-1">
                    <Link
                      v-for="child in item.children"
                      :key="child.name"
                      :href="child.href"
                      class="flex items-center gap-3 px-4 py-2 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all text-sm"
                      active-class="bg-primary/10 text-primary"
                    >
                      <component :is="child.icon" class="w-4 h-4" />
                      <span>{{ child.name }}</span>
                    </Link>
                  </div>
                </div>

                <!-- Mobile: single link to parent -->
                <Link
                  :href="item.href"
                  class="lg:hidden flex items-center gap-3 px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
                  active-class="bg-primary/10 text-primary"
                >
                  <component :is="item.icon" class="w-5 h-5 group-hover:scale-110 transition-transform" />
                  <span class="font-medium">{{ item.name }}</span>
                </Link>
              </template>

              <!-- Plain item -->
              <Link
                v-else
                :href="item.href"
                class="flex items-center gap-3 px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
                active-class="bg-primary/10 text-primary"
              >
                <component :is="item.icon" class="w-5 h-5 group-hover:scale-110 transition-transform" />
                <span class="font-medium">{{ item.name }}</span>
              </Link>
            </template>
          </div>
        </div>
      </nav>

      <!-- Tenant subdomain footer (multi-tenant mode only) -->
      <div
        v-if="subdomainUrl"
        class="shrink-0 border-t border-border/50 p-4 bg-surface dark:bg-zinc-900/50"
      >
        <div class="flex items-center gap-2 mb-1.5">
          <PhGlobe class="w-3.5 h-3.5 text-muted" />
          <span class="text-xs font-semibold uppercase tracking-wider text-muted">
            Seu endereço
          </span>
        </div>
        <div class="flex items-center gap-1.5 bg-white dark:bg-zinc-800 border border-border/50 rounded-lg px-2.5 py-1.5">
          <a
            :href="subdomainUrl"
            target="_blank"
            rel="noopener"
            class="flex-1 text-xs text-text dark:text-white font-mono truncate hover:text-primary transition-colors"
            :title="subdomainUrl"
          >
            {{ subdomainUrl.replace(/^https?:\/\//, '') }}
          </a>
          <button
            type="button"
            @click="copySubdomain"
            class="shrink-0 p-1 text-muted hover:text-primary transition-colors"
            :title="copied ? 'Copiado!' : 'Copiar URL'"
            :aria-label="copied ? 'Copiado!' : 'Copiar URL'"
          >
            <PhCheck v-if="copied" class="w-3.5 h-3.5 text-success" />
            <PhCopy v-else class="w-3.5 h-3.5" />
          </button>
        </div>
      </div>
    </aside>

    <!-- Main content -->
    <div class="lg:pl-64">
      <CashRegisterStatusBanner v-if="page.props.auth.user" />

      <CashRegisterStaleCleanupBanner v-if="page.props.auth.user?.role === 'admin'" />

      <!-- Top bar -->
      <header class="h-16 bg-white dark:bg-zinc-900 border-b border-border/50 flex items-center justify-between px-4 sticky top-0 z-30">
        <div class="flex items-center gap-4">
          <button
            @click="showingSidebar = true"
            class="lg:hidden p-2 text-muted hover:text-text dark:hover:text-white"
          >
            <PhList class="w-6 h-6" />
          </button>
          <h1 class="text-lg font-semibold text-text dark:text-white">{{ title }}</h1>
        </div>

        <div class="flex items-center gap-3">
          <!-- Admin Console pill (super-admin only) -->
          <Link
            v-if="page.props.auth.user?.is_super_admin"
            href="/admin"
            class="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-amber-900 bg-amber-100 hover:bg-amber-200 rounded-full transition-colors"
          >
            <PhShield class="w-3.5 h-3.5" />
            Console
          </Link>

          <!-- Notifications -->
          <button class="p-2 text-muted hover:text-primary transition-colors relative">
            <PhBell class="w-5 h-5" />
            <span class="absolute top-1 right-1 w-2 h-2 bg-danger rounded-full"></span>
          </button>

          <!-- User menu -->
          <div class="flex items-center gap-3 pl-3 border-l border-border/50">
            <div class="text-right hidden sm:block">
              <p class="text-sm font-medium text-text dark:text-white">{{ $page.props.auth.user?.name }}</p>
              <p class="text-xs text-muted">
                <span v-if="organization">{{ organization.name }}</span>
                <span v-if="organization && $page.props.auth.user" class="mx-1">·</span>
                <span v-if="$page.props.auth.user?.role === 'admin'">Admin</span>
                <span v-else>Atendente</span>
              </p>
            </div>
            <button @click="logout" class="p-2 text-muted hover:text-danger transition-colors" title="Sair">
              <PhSignOut class="w-5 h-5" />
            </button>
          </div>
        </div>
      </header>

      <!-- Page content -->
      <main class="p-6">
        <slot />
      </main>
    </div>
  </div>
</template>
