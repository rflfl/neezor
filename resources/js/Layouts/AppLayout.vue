<script setup lang="ts">
import { ref, watch, onMounted, onUnmounted } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhSignOut, PhList, PhX, PhBell, PhCaretDown, PhShield, PhBuildings, PhCheck, PhSun, PhMoon } from '@phosphor-icons/vue';
import AppReconsentBanner from '@/Components/AppReconsentBanner.vue';
import ImpersonationBanner from '@/Components/Admin/ImpersonationBanner.vue';
import { useNavigation, type NavGroup, type NavItem } from '@/composables/useNavigation';
import { useNotifications, type AppNotification } from '@/composables/useNotifications';
import { useApi } from '@/composables/useApi';
import { useTheme } from '@/composables/useTheme';

defineProps({
  title: String,
});

type OrganizationShared = {
  id: number;
  name: string;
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
      organizations: { id: number; name: string }[];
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
const { groups } = useNavigation();

const organization = page.props.auth.organization;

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

const logout = () => {
  router.post(route('logout'));
};

const { notifications, unreadCount, fetchNotifications, refreshUnreadCount, markAsRead, markAllAsRead } = useNotifications();

const showingNotifications = ref(false);
let pollTimer: ReturnType<typeof setInterval> | undefined;

const toggleNotifications = () => {
  showingNotifications.value = !showingNotifications.value;
  if (showingNotifications.value) {
    fetchNotifications();
  }
};

const handleNotificationClick = async (notification: AppNotification) => {
  await markAsRead(notification);
  showingNotifications.value = false;
  if (notification.data.url) {
    router.visit(notification.data.url);
  }
};

const timeAgo = (dateStr: string): string => {
  const diffMs = Date.now() - new Date(dateStr).getTime();
  const minutes = Math.floor(diffMs / 60000);
  if (minutes < 1) return 'agora';
  if (minutes < 60) return `há ${minutes} min`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `há ${hours}h`;
  const days = Math.floor(hours / 24);
  return `há ${days}d`;
};

const { theme, toggleTheme, initTheme } = useTheme();

onMounted(() => {
  initTheme();
  refreshUnreadCount();
  pollTimer = setInterval(refreshUnreadCount, 30000);
});

const { post: apiPost } = useApi();

const showingOrgSwitcher = ref(false);

const toggleOrgSwitcher = () => {
  showingOrgSwitcher.value = !showingOrgSwitcher.value;
};

const switchOrganization = async (organizationId: number) => {
  if (organizationId === page.props.auth.organization?.id) {
    showingOrgSwitcher.value = false;
    return;
  }

  try {
    await apiPost('/organization/switch', { organization_id: organizationId });
    window.location.href = '/dashboard';
  } catch (e) {
    console.error('Failed to switch organization', e);
    showingOrgSwitcher.value = false;
  }
};

onUnmounted(() => {
  if (pollTimer) clearInterval(pollTimer);
});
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
                      :class="{ 'bg-primary/10 text-primary font-medium': $page.url.startsWith(child.href) }"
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
                  :class="{ 'bg-primary/10 text-primary': $page.url.startsWith(item.href) }"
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
                :class="{ 'bg-primary/10 text-primary': $page.url.startsWith(item.href) }"
              >
                <component :is="item.icon" class="w-5 h-5 group-hover:scale-110 transition-transform" />
                <span class="font-medium">{{ item.name }}</span>
              </Link>
            </template>
          </div>
        </div>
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
          <div class="relative">
            <button
              @click="toggleNotifications"
              class="p-2 text-muted hover:text-primary transition-colors relative"
            >
              <PhBell class="w-5 h-5" />
              <span
                v-if="unreadCount > 0"
                class="absolute top-1 right-1 w-2 h-2 bg-danger rounded-full"
              ></span>
            </button>

            <div v-if="showingNotifications" class="fixed inset-0 z-40" @click="showingNotifications = false"></div>

            <div
              v-if="showingNotifications"
              class="absolute right-0 mt-2 w-80 max-h-96 overflow-y-auto bg-white dark:bg-zinc-900 border border-border/50 rounded-xl shadow-lg z-50"
            >
              <div class="flex items-center justify-between px-4 py-3 border-b border-border/50">
                <span class="font-semibold text-sm text-text dark:text-white">Notificações</span>
                <button
                  v-if="unreadCount > 0"
                  @click="markAllAsRead"
                  class="text-xs text-primary hover:underline"
                >
                  Marcar todas como lidas
                </button>
              </div>

              <div v-if="notifications.length === 0" class="px-4 py-8 text-center text-sm text-muted">
                Nenhuma notificação por aqui.
              </div>

              <button
                v-for="notification in notifications"
                :key="notification.id"
                @click="handleNotificationClick(notification)"
                class="w-full text-left px-4 py-3 border-b border-border/50 last:border-b-0 hover:bg-primary/5 transition-colors"
                :class="{ 'bg-primary/5': !notification.read_at }"
              >
                <div class="flex items-start gap-2">
                  <span
                    v-if="!notification.read_at"
                    class="mt-1.5 w-1.5 h-1.5 rounded-full bg-primary shrink-0"
                  ></span>
                  <span v-else class="mt-1.5 w-1.5 h-1.5 shrink-0"></span>
                  <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-text dark:text-white">{{ notification.data.title }}</p>
                    <p class="text-xs text-muted mt-0.5">{{ notification.data.message }}</p>
                    <p class="text-xs text-muted mt-1">{{ timeAgo(notification.created_at) }}</p>
                  </div>
                </div>
              </button>
            </div>
          </div>

          <!-- Theme toggle -->
          <button
            @click="toggleTheme"
            class="p-2 text-muted hover:text-primary dark:hover:text-primary-200 transition-colors"
            :title="theme === 'dark' ? 'Ativar tema claro' : 'Ativar tema escuro'"
          >
            <PhSun v-if="theme === 'dark'" class="w-5 h-5" />
            <PhMoon v-else class="w-5 h-5" />
          </button>

          <!-- Organization switcher -->
          <div v-if="(page.props.auth.user?.organizations.length ?? 0) > 1" class="relative">
            <button
              @click="toggleOrgSwitcher"
              class="p-2 text-muted hover:text-primary transition-colors relative"
              title="Trocar organização"
            >
              <PhBuildings class="w-5 h-5" />
            </button>

            <div v-if="showingOrgSwitcher" class="fixed inset-0 z-40" @click="showingOrgSwitcher = false"></div>

            <div
              v-if="showingOrgSwitcher"
              class="absolute right-0 mt-2 w-64 max-h-96 overflow-y-auto bg-white dark:bg-zinc-900 border border-border/50 rounded-xl shadow-lg z-50"
            >
              <div class="px-4 py-3 border-b border-border/50">
                <span class="font-semibold text-sm text-text dark:text-white">Organizações</span>
              </div>

              <button
                v-for="org in page.props.auth.user?.organizations"
                :key="org.id"
                @click="switchOrganization(org.id)"
                class="w-full text-left px-4 py-3 border-b border-border/50 last:border-b-0 hover:bg-primary/5 transition-colors flex items-center justify-between gap-2"
                :class="{ 'bg-primary/5': org.id === page.props.auth.organization?.id }"
              >
                <span
                  class="text-sm text-text dark:text-white"
                  :class="{ 'font-semibold': org.id === page.props.auth.organization?.id }"
                >
                  {{ org.name }}
                </span>
                <PhCheck
                  v-if="org.id === page.props.auth.organization?.id"
                  class="w-4 h-4 text-primary shrink-0"
                />
              </button>
            </div>
          </div>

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
