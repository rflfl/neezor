<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhHouse, PhCalendar, PhUsers, PhScissors, PhWallet, PhChartLine, PhGear, PhSignOut, PhList, PhX, PhBell, PhClipboardText, PhUserCircle, PhQuestion, PhArrowUp, PhArrowDown, PhMinus, PhPlus, PhCaretDown, PhPackage, PhUser } from '@phosphor-icons/vue';
import AppReconsentBanner from '@/Components/AppReconsentBanner.vue';
import CashRegisterStaleCleanupBanner from '@/Components/CashRegisterStaleCleanupBanner.vue';

defineProps({
  title: String,
});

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
    } | null;
  };
}>();

const showingSidebar = ref(false);
const cashMenuOpen = ref(false);

const navigation = [
  { name: 'Dashboard', href: '/dashboard', icon: PhHouse },
  { name: 'Agenda', href: '/agenda', icon: PhCalendar },
  { name: 'Lançamentos', href: '/lancamentos', icon: PhClipboardText },
  { name: 'Clientes', href: '/clientes', icon: PhUsers },
  { name: 'Profissionais', href: '/profissionais', icon: PhUserCircle },
  { name: 'Serviços', href: '/servicos', icon: PhScissors },
  { name: 'Pacotes', href: '/pacotes', icon: PhPackage },
  { name: 'Relatórios', href: '/relatorios', icon: PhChartLine },
  { name: 'Meus Dados', href: '/meus-dados', icon: PhUser },
  { name: 'Suporte', href: '/suporte', icon: PhQuestion },
];

const cashSubmenu = [
  { name: 'Visão Geral', href: '/caixa', icon: PhWallet },
  { name: 'Entradas', href: '/caixa/transacoes/entrada', icon: PhArrowUp },
  { name: 'Saídas', href: '/caixa/transacoes/saida', icon: PhArrowDown },
  { name: 'Sangrias', href: '/caixa/transacoes/sangria', icon: PhMinus },
  { name: 'Suprimentos', href: '/caixa/transacoes/suprimento', icon: PhPlus },
];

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

    <CashRegisterStaleCleanupBanner v-if="page.props.auth.user?.role === 'admin'" />

    <!-- Mobile sidebar backdrop -->
    <div
      v-if="showingSidebar"
      class="fixed inset-0 z-40 bg-black/50 lg:hidden"
      @click="showingSidebar = false"
    ></div>

    <!-- Sidebar -->
    <aside
      :class="[
        'fixed top-0 left-0 z-50 h-screen w-64 bg-white dark:bg-zinc-900 border-r border-border/50 transform transition-transform duration-300 lg:translate-x-0',
        showingSidebar ? 'translate-x-0' : '-translate-x-full'
      ]"
    >
      <!-- Logo -->
      <div class="h-16 flex items-center justify-center border-b border-border/50">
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
      <nav class="p-4 space-y-1">
        <Link
          v-for="item in navigation.slice(0, 6)"
          :key="item.name"
          :href="item.href"
          class="flex items-center gap-3 px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
          active-class="bg-primary/10 text-primary"
        >
          <component :is="item.icon" class="w-5 h-5 group-hover:scale-110 transition-transform" />
          <span class="font-medium">{{ item.name }}</span>
        </Link>

        <!-- Cash Register with Submenu (Desktop) -->
        <div class="hidden lg:block">
          <button
            @click="cashMenuOpen = !cashMenuOpen"
            class="w-full flex items-center justify-between px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
            :class="{ 'bg-primary/10 text-primary': $page.url.startsWith('/caixa') }"
          >
            <div class="flex items-center gap-3">
              <PhWallet class="w-5 h-5 group-hover:scale-110 transition-transform" />
              <span class="font-medium">Caixa</span>
            </div>
            <PhCaretDown class="w-4 h-4 transition-transform" :class="{ 'rotate-180': cashMenuOpen }" />
          </button>

          <div v-if="cashMenuOpen" class="ml-4 mt-1 space-y-1">
            <Link
              v-for="item in cashSubmenu"
              :key="item.name"
              :href="item.href"
              class="flex items-center gap-3 px-4 py-2 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all text-sm"
              active-class="bg-primary/10 text-primary"
            >
              <component :is="item.icon" class="w-4 h-4" />
              <span>{{ item.name }}</span>
            </Link>
          </div>
        </div>

        <!-- Simple Caixa link for mobile -->
        <Link
          href="/caixa"
          class="lg:hidden flex items-center gap-3 px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
          active-class="bg-primary/10 text-primary"
        >
          <PhWallet class="w-5 h-5 group-hover:scale-110 transition-transform" />
          <span class="font-medium">Caixa</span>
        </Link>

        <Link
          v-for="item in navigation.slice(6)"
          :key="item.name"
          :href="item.href"
          class="flex items-center gap-3 px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
          active-class="bg-primary/10 text-primary"
        >
          <component :is="item.icon" class="w-5 h-5 group-hover:scale-110 transition-transform" />
          <span class="font-medium">{{ item.name }}</span>
        </Link>
      </nav>

      <!-- Bottom section -->
      <div class="absolute bottom-0 left-0 right-0 p-4 border-t border-border/50">
        <Link
          href="/settings"
          class="flex items-center gap-3 px-4 py-3 rounded-xl text-muted hover:text-primary hover:bg-primary/5 transition-all group"
        >
          <PhGear class="w-5 h-5" />
          <span class="font-medium">Configurações</span>
        </Link>
      </div>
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
          <!-- Notifications -->
          <button class="p-2 text-muted hover:text-primary transition-colors relative">
            <PhBell class="w-5 h-5" />
            <span class="absolute top-1 right-1 w-2 h-2 bg-danger rounded-full"></span>
          </button>

          <!-- User menu -->
          <div class="flex items-center gap-3 pl-3 border-l border-border/50">
            <div class="text-right hidden sm:block">
              <p class="text-sm font-medium text-text dark:text-white">{{ $page.props.auth.user?.name }}</p>
              <p class="text-xs text-muted">Admin</p>
            </div>
            <button @click="logout" class="p-2 text-muted hover:text-danger transition-colors">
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