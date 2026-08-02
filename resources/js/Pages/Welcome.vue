<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { PhArrowRight, PhCheckCircle, PhStar, PhQuotes, PhCaretDown } from '@phosphor-icons/vue';

interface Plan {
  slug: string;
  name: string;
  description: string;
  price_cents: number;
  trial_days: number;
  max_professionals: number | null;
}

const props = defineProps<{
  canLogin: boolean;
  canRegister: boolean;
  plans: Plan[];
}>();

function formatPrice(cents: number): string {
  return (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

const isScrolled = ref(false);
const jsonLdScript = ref<HTMLScriptElement | null>(null);

const cheapestPlanPrice = computed(() => {
  if (!props.plans.length) return '0';
  return (props.plans[0].price_cents / 100).toFixed(2);
});

// SEO + Schema
const jsonLd = computed(() => ({
  '@context': 'https://schema.org',
  '@type': 'SoftwareApplication',
  'name': 'Neezor',
  'applicationCategory': 'BusinessApplication',
  'description': 'Neezor é o sistema completo para gestão de salão de beleza. Controle agenda, clientes, caixa, comissões e lucro mensal em uma plataforma simples e moderna.',
  'operatingSystem': 'Web',
  'offers': {
    '@type': 'Offer',
    'price': cheapestPlanPrice.value,
    'priceCurrency': 'BRL',
  },
  'aggregateRating': {
    '@type': 'AggregateRating',
    'ratingValue': '4.9',
    'ratingCount': '128',
  },
}));

onMounted(() => {
  window.addEventListener('scroll', () => {
    isScrolled.value = window.scrollY > 20;
  });

  const script = document.createElement('script');
  script.type = 'application/ld+json';
  script.textContent = JSON.stringify(jsonLd.value);
  document.head.appendChild(script);
  jsonLdScript.value = script;
});

// Keep the JSON-LD script element in sync with the `jsonLd` computed.
watch(
  jsonLd,
  (newValue) => {
    if (jsonLdScript.value) {
      jsonLdScript.value.textContent = JSON.stringify(newValue);
    }
  },
  { deep: true },
);

onUnmounted(() => {
  if (jsonLdScript.value) {
    document.head.removeChild(jsonLdScript.value);
    jsonLdScript.value = null;
  }
});

// FAQ
const activeFaq = ref<number | null>(null);
function toggleFaq(index: number) {
  activeFaq.value = activeFaq.value === index ? null : index;
}

const faqItems = [
  {
    question: 'Quanto tempo leva para começar?',
    answer: 'Menos de 2 minutos. Cadastre seus serviços e profissionais, e você já pode usar a agenda. Não precisa instalar nada, nem fazer treinamento. A interface é tão intuitiva que qualquer pessoa do seu salão aprende rapidinho.',
  },
  {
    question: 'Preciso pagar para testar?',
    answer: 'Não. Oferecemos 14 dias grátis com acesso completo a todas as funcionalidades. Você só começa a pagar se gostar — e pode cancelar quando quiser, sem burocracia.',
  },
  {
    question: 'O Neezor calcula as comissões automaticamente?',
    answer: 'Sim! Você cadastra o percentual de cada profissional por serviço, e o sistema calcula exatamente quanto cada uma ganhou. Você sabe quanto entra de lucro líquido sem precisar de calculadora.',
  },
  {
    question: 'Funciona no celular?',
    answer: 'Perfeito no celular. Suas profissionais podem ver a agenda pelo tablet ou celular sem instalar app. Você controla o caixa de onde estiver.',
  },
  {
    question: 'Meus dados estão seguros?',
    answer: 'Blindados. Criptografia SSL, backup diário, e infraestrutura na AWS. Seus dados e os das suas clientes nunca são compartilhados. LGPD compliant.',
  },
];

// Testimonials
const testimonials = [
  {
    name: 'Marina Santos',
    role: 'Dono, Espaço Beleza Plus',
    text: 'Passei anos calculando comissão na mão e sempre errava. Agora tenho 15 profissionais e o Neezor nunca falha. Minha contadora elogiou a organização.',
  },
  {
    name: 'Patricia Lima',
    role: 'Gestora, Studio Patricia',
    text: 'Economizo pelo menos 1 hora por dia no fechamento. Uso o celular para lançar tudo durante o expediente e no final o sistema já me mostra o resumo.',
  },
  {
    name: 'Renata Oliveira',
    role: 'Dono, Beleza em Foco',
    text: 'Meu faturamento aumentou desde que comecei a usar. Não por mágica — é que finalmente conseguia enxergar os dados e tomar decisão real.',
  },
];

// Features
const features = [
  {
    image: '/images/landing/feature-agenda.webp',
    title: 'Agenda Inteligente',
    description: 'Visualize por dia, semana ou profissional. Encaixe clientes na hora. Sem conflitos de horário, sem bagunça.',
    bg: 'bg-rebrand-sky-50',
  },
  {
    image: '/images/landing/feature-clientes.webp',
    title: 'Clientes em Foco',
    description: 'Histórico completo: últimos serviços, preferências e aniversário. Ofereça um atendimento cada vez mais personalizado.',
    bg: 'bg-rebrand-violet-50',
  },
  {
    image: '/images/landing/feature-comissoes.webp',
    title: 'Comissões Corretas',
    description: 'Cadastre o percentual por profissional e pronto. O Neezor calcula automaticamente, sem erro, sem planilha, sem discussão.',
    bg: 'bg-rebrand-magenta-50',
  },
  {
    image: '/images/landing/feature-lucro.webp',
    title: 'Lucro Real',
    description: 'Quanto entrou, quanto foi em comissão, quanto ficou pro salão. Relatórios mensais claros para você crescer de verdade.',
    bg: 'bg-rebrand-lime-50',
  },
  {
    image: '/images/landing/feature-servicos.webp',
    title: 'Catálogo de Serviços',
    description: 'Cadastre os seus serviços com valor, duração e comissão. Atualize preços em um clique apenas.',
    bg: 'bg-rebrand-teal-50',
  },
  {
    image: '/images/landing/feature-lancamento.webp',
    title: 'Lançamento em 3 Segundos',
    description: 'Registre atendimentos rapidamente. Ideal para salões movimentados onde cada minuto é precioso.',
    bg: 'bg-rebrand-sky-50',
  },
];

// Steps
const steps = [
  {
    number: '01',
    title: 'Crie sua conta e personalize',
    description: 'Cadastre o salão, seus serviços, preços e profissionais. Escolha as cores e adicione o logo — o sistema já fica com a cara do seu negócio.',
  },
  {
    number: '02',
    title: 'Compartilhe seu link de agendamento',
    description: 'Cole o link no Instagram, WhatsApp ou no seu site. Clientes agendam sozinhos, 24 horas por dia, sem depender de você responder.',
  },
  {
    number: '03',
    title: 'Automatize lembretes e cobranças',
    description: 'Configure os lembretes automáticos e aceite pagamentos online. O sistema reduz faltas e garante que você receba antes.',
  },
  {
    number: '04',
    title: 'Acompanhe e escale',
    description: 'Com os dashboards e relatórios, entenda o que funciona no seu negócio e tome decisões mais inteligentes para crescer.',
  },
];
</script>

<template>
  <Head>
    <title>Neezor — Sistema para Salão de Beleza: Agenda, Caixa e Comissões</title>
    <meta name="description" content="Neezor é o sistema completo para gestão de salão de beleza. Controle agenda online, caixa diário, comissões automáticas, clientes e lucro mensal. Teste grátis." />
    <meta name="keywords" content="sistema para salão de beleza, gestão de salão, agenda de salão, controle de comissões, caixa de salão, software para cabeleireiro" />
    <meta property="og:title" content="Neezor — Sistema para Salão de Beleza" />
    <meta property="og:description" content="Agenda, caixa, comissões e clientes em um só lugar. Feito para salões que querem crescer." />
    <meta property="og:type" content="website" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="Neezor — Sistema para Salão de Beleza" />
    <meta name="twitter:description" content="Agenda, caixa, comissões e clientes em um só lugar." />

    <!-- Rebrand fonts (scoped to this page — see docs/technical/LANDING_REBRAND.md) -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700&display=swap" rel="stylesheet" />
    <link href="https://fonts.bunny.net/css?family=gabarito:600,700,800,900&display=swap" rel="stylesheet" />
  </Head>

  <div class="min-h-screen bg-white text-slate-700 overflow-x-hidden font-rebrand-sans">
    <!-- Navbar -->
    <nav
      class="fixed top-0 left-0 right-0 z-50 transition-all duration-300"
      :class="isScrolled ? 'bg-white/80 backdrop-blur-xl border-b border-slate-200 py-3 shadow-sm' : 'bg-transparent py-5'"
    >
      <div class="max-w-7xl mx-auto px-6 flex items-center justify-between">
        <div class="flex items-center gap-3">
          <img src="/images/neezor.svg" alt="Neezor" class="h-9 w-auto" />
          <span class="font-rebrand-display text-xl font-bold tracking-tight text-slate-900">Neezor</span>
        </div>
        <div class="hidden md:flex items-center gap-8 text-sm font-medium text-slate-600">
          <a href="#solucoes" class="hover:text-rebrand-violet-600 transition-colors">Soluções</a>
          <a href="#como-funciona" class="hover:text-rebrand-violet-600 transition-colors">Como Funciona</a>
          <a href="#precos" class="hover:text-rebrand-violet-600 transition-colors">Preços</a>
          <a href="#depoimentos" class="hover:text-rebrand-violet-600 transition-colors">Depoimentos</a>
          <a href="#faq" class="hover:text-rebrand-violet-600 transition-colors">FAQ</a>
        </div>
        <div class="flex items-center gap-3">
          <Link
            href="/login"
            class="hidden sm:inline-flex text-sm font-medium text-slate-600 hover:text-slate-900 transition-colors"
          >
            Entrar
          </Link>
          <Link
            href="/register"
            class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-semibold text-white rounded-full bg-gradient-to-r from-rebrand-violet to-rebrand-magenta hover:from-rebrand-violet-600 hover:to-rebrand-magenta-600 transition-all shadow-lg shadow-rebrand-violet-500/25 hover:shadow-rebrand-violet-500/40 hover:-translate-y-0.5"
          >
            Começar Grátis
            <PhArrowRight class="w-4 h-4" />
          </Link>
        </div>
      </div>
    </nav>

    <!-- Hero Section -->
    <section class="relative pt-32 pb-20 md:pt-44 md:pb-28 overflow-hidden">
      <div class="absolute inset-0 overflow-hidden pointer-events-none">
        <div class="absolute -top-32 -right-32 w-[550px] h-[550px] rounded-full bg-rebrand-sky-200/40 blur-[120px]" />
        <div class="absolute top-40 -left-32 w-[500px] h-[500px] rounded-full bg-rebrand-magenta-100/50 blur-[100px]" />
        <div class="absolute bottom-0 right-1/4 w-[400px] h-[400px] rounded-full bg-rebrand-lime-100/40 blur-[100px]" />
      </div>

      <div class="relative max-w-7xl mx-auto px-6">
        <div class="max-w-4xl mx-auto text-center">
          <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white border border-slate-200 shadow-sm text-sm text-rebrand-violet-700 mb-8 animate-fade-in">
            <span class="relative flex h-2 w-2">
              <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rebrand-magenta-400 opacity-75"></span>
              <span class="relative inline-flex rounded-full h-2 w-2 bg-rebrand-magenta-500"></span>
            </span>
            Novo — Teste grátis por 14 dias
          </div>

          <h1 class="font-rebrand-display text-5xl md:text-7xl lg:text-8xl font-bold leading-[1.1] tracking-tight mb-8 text-slate-900">
            Gerencie seu salão com
            <span class="bg-gradient-to-r from-rebrand-sky-500 via-rebrand-violet-500 to-rebrand-magenta-500 bg-clip-text text-transparent">
              inteligência e elegância
            </span>
          </h1>

          <p class="text-lg md:text-xl text-slate-600 max-w-2xl mx-auto mb-10 leading-relaxed">
            Agendamentos automáticos, controle de comissões e relatórios financeiros, tudo em um só lugar.
            O sistema que salões de beleza brasileiros escolhem para crescer.
          </p>

          <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
            <Link
              href="/register"
              class="group inline-flex items-center gap-2 px-8 py-4 text-base font-semibold text-white rounded-full bg-gradient-to-r from-rebrand-violet to-rebrand-magenta hover:from-rebrand-violet-600 hover:to-rebrand-magenta-600 transition-all shadow-xl shadow-rebrand-violet-500/25 hover:shadow-rebrand-violet-500/40 hover:-translate-y-1"
            >
              Começar agora
              <PhArrowRight class="w-5 h-5 group-hover:translate-x-1 transition-transform" />
            </Link>
            <a
              href="#solucoes"
              class="inline-flex items-center gap-2 px-8 py-4 text-base font-semibold text-slate-700 rounded-full border border-slate-200 hover:border-slate-300 hover:bg-slate-50 transition-all"
            >
              Ver Detalhes
            </a>
          </div>

          <div class="mt-16 flex items-center justify-center gap-8 text-slate-500 text-sm flex-wrap">
            <div class="flex items-center gap-2">
              <PhCheckCircle class="w-4 h-4 text-rebrand-teal-500" />
              <span>Sem cartão</span>
            </div>
            <div class="flex items-center gap-2">
              <PhCheckCircle class="w-4 h-4 text-rebrand-teal-500" />
              <span>Setup em 2 min</span>
            </div>
            <div class="flex items-center gap-2">
              <PhCheckCircle class="w-4 h-4 text-rebrand-teal-500" />
              <span>Cancele quando quiser</span>
            </div>
          </div>
        </div>

        <div class="relative mt-16 md:mt-20 max-w-4xl mx-auto">
          <div class="absolute -inset-4 bg-gradient-to-br from-rebrand-sky-200/40 via-rebrand-violet-200/40 to-rebrand-magenta-200/40 rounded-[2rem] blur-2xl -z-10" />
          <img
            src="/images/landing/hero-mockup.webp"
            alt="Painel do Neezor mostrando agenda, caixa e relatórios"
            class="w-full rounded-3xl border border-slate-200 shadow-2xl shadow-slate-900/10"
          />
          <div class="absolute -bottom-6 -left-6 hidden sm:flex items-center gap-3 bg-white rounded-2xl border border-slate-200 shadow-xl px-4 py-3">
            <img src="/images/landing/brand-mark.webp" alt="" class="w-10 h-10" />
            <div>
              <div class="text-sm font-bold text-slate-900">Neezor</div>
              <div class="text-xs text-slate-500">Gestão para Salão de Estética e Beleza</div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Features Section -->
    <section id="solucoes" class="py-24 md:py-32 relative">
      <div class="max-w-7xl mx-auto px-6 relative">
        <div class="text-center max-w-2xl mx-auto mb-16">
          <span class="text-rebrand-violet-600 text-sm font-semibold tracking-wider uppercase">Soluções</span>
          <h2 class="font-rebrand-display text-4xl md:text-5xl font-bold text-slate-900 mt-3 mb-4">
            Tudo que seu
            <span class="bg-gradient-to-r from-rebrand-sky-500 to-rebrand-violet-500 bg-clip-text text-transparent">salão</span>
            precisa para crescer
          </h2>
          <p class="text-slate-600 text-lg">
            Do agendamento ao fechamento de caixa. O Neezor centraliza a operação completa do seu negócio de beleza.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          <div
            v-for="(feature, i) in features"
            :key="i"
            class="group relative p-8 rounded-3xl bg-white border border-slate-200 hover:border-slate-300 hover:shadow-xl hover:shadow-slate-900/5 transition-all duration-300 hover:-translate-y-1"
          >
            <div class="w-16 h-16 rounded-2xl flex items-center justify-center mb-6" :class="feature.bg">
              <img :src="feature.image" :alt="feature.title" class="w-10 h-10 object-contain" />
            </div>
            <h3 class="text-xl font-semibold text-slate-900 mb-3">{{ feature.title }}</h3>
            <p class="text-slate-600 leading-relaxed">{{ feature.description }}</p>
          </div>
        </div>
      </div>
    </section>

    <!-- How it Works -->
    <section id="como-funciona" class="py-24 md:py-32 relative bg-slate-50/70 border-y border-slate-100">
      <div class="max-w-7xl mx-auto px-6 relative">
        <div class="text-center max-w-2xl mx-auto mb-16">
          <span class="text-rebrand-violet-600 text-sm font-semibold tracking-wider uppercase">Como Funciona</span>
          <h2 class="font-rebrand-display text-4xl md:text-5xl font-bold text-slate-900 mt-3 mb-4">
            Comece em quatro etapas simples
          </h2>
          <p class="text-slate-600 text-lg">
            Deixe a planilha de lado. O Neezor foi feito por quem entende a rotina de um salão.
          </p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 lg:gap-16 items-center">
          <img
            src="/images/landing/steps-illustration.webp"
            alt=""
            class="w-full max-w-md mx-auto lg:mx-0"
          />

          <div class="space-y-8">
            <div v-for="(step, i) in steps" :key="i" class="flex gap-5">
              <div class="flex-shrink-0 w-12 h-12 rounded-2xl bg-white border border-slate-200 shadow-sm flex items-center justify-center">
                <span class="font-rebrand-display text-lg font-bold bg-gradient-to-br from-rebrand-sky-500 to-rebrand-magenta-500 bg-clip-text text-transparent">{{ step.number }}</span>
              </div>
              <div>
                <h3 class="text-lg font-semibold text-slate-900 mb-1">{{ step.title }}</h3>
                <p class="text-slate-600 leading-relaxed">{{ step.description }}</p>
              </div>
            </div>
          </div>
        </div>

        <div class="text-center mt-16">
          <Link
            href="/register"
            class="inline-flex items-center gap-2 px-8 py-4 text-base font-semibold text-white rounded-full bg-gradient-to-r from-rebrand-violet to-rebrand-magenta hover:from-rebrand-violet-600 hover:to-rebrand-magenta-600 transition-all shadow-lg shadow-rebrand-violet-500/25 hover:-translate-y-0.5"
          >
            Teste gratuitamente
          </Link>
        </div>
      </div>
    </section>

    <!-- Pricing -->
    <section id="precos" class="py-24 md:py-32 relative">
      <img src="/images/landing/pricing-divider.webp" alt="" class="mx-auto w-full max-w-md opacity-60 mb-12" />

      <div class="max-w-7xl mx-auto px-6 relative">
        <div class="text-center max-w-2xl mx-auto mb-16">
          <span class="text-rebrand-violet-600 text-sm font-semibold tracking-wider uppercase">Preços</span>
          <h2 class="font-rebrand-display text-4xl md:text-5xl font-bold text-slate-900 mt-3 mb-4">
            Invista no seu crescimento, sem surpresas
          </h2>
          <p class="text-slate-600 text-lg">
            Escolha o plano do tamanho do seu salão hoje. Sem taxa de adesão, sem letras miúdas — e você
            pode trocar de plano quando crescer.
          </p>
        </div>

        <div v-if="plans.length" class="grid grid-cols-1 md:grid-cols-3 gap-6 max-w-5xl mx-auto">
          <div
            v-for="plan in plans"
            :key="plan.slug"
            class="relative rounded-3xl border p-8 flex flex-col"
            :class="plan.slug === 'pro'
              ? 'border-rebrand-violet-300 bg-gradient-to-b from-rebrand-violet-50 to-white shadow-xl shadow-rebrand-violet-500/10 md:-translate-y-2'
              : 'border-slate-200 bg-white'"
          >
            <div
              v-if="plan.slug === 'pro'"
              class="absolute -top-3 left-1/2 -translate-x-1/2 px-4 py-1 rounded-full bg-gradient-to-r from-rebrand-violet to-rebrand-magenta text-white text-xs font-semibold whitespace-nowrap"
            >
              Mais popular
            </div>
            <h3 class="text-lg font-semibold text-slate-900">{{ plan.name }}</h3>
            <p class="text-sm text-slate-500 mt-1 mb-6">{{ plan.description }}</p>
            <div class="mb-2">
              <span class="font-rebrand-display text-4xl font-bold text-slate-900">{{ formatPrice(plan.price_cents) }}</span>
              <span class="text-slate-500">/mês</span>
            </div>
            <p v-if="plan.max_professionals" class="text-sm text-slate-600 mb-8">
              Inclui até {{ plan.max_professionals }} profissionais
            </p>
            <Link
              href="/register"
              class="mt-auto inline-flex items-center justify-center gap-2 px-6 py-3 rounded-full text-sm font-semibold transition-all"
              :class="plan.slug === 'pro'
                ? 'text-white bg-gradient-to-r from-rebrand-violet to-rebrand-magenta hover:from-rebrand-violet-600 hover:to-rebrand-magenta-600 shadow-lg shadow-rebrand-violet-500/25'
                : 'text-slate-900 border border-slate-200 hover:border-slate-300 hover:bg-slate-50'"
            >
              Testar por {{ plan.trial_days }} dias
            </Link>
          </div>
        </div>
      </div>
    </section>

    <!-- Testimonials -->
    <section id="depoimentos" class="py-24 md:py-32 relative bg-slate-50/70 border-y border-slate-100">
      <div class="max-w-7xl mx-auto px-6 relative">
        <div class="text-center max-w-2xl mx-auto mb-16">
          <span class="text-rebrand-violet-600 text-sm font-semibold tracking-wider uppercase">Depoimentos</span>
          <h2 class="font-rebrand-display text-4xl md:text-5xl font-bold text-slate-900 mt-3 mb-4">
            O que dizem nossas clientes
          </h2>
          <p class="text-slate-600 text-lg">
            Salões de todos os tamanhos estão economizando horas de trabalho manual com o Neezor.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div
            v-for="(t, i) in testimonials"
            :key="i"
            class="relative p-8 rounded-3xl bg-white border border-slate-200 hover:border-slate-300 hover:shadow-lg transition-all duration-300 hover:-translate-y-1"
          >
            <PhQuotes class="w-8 h-8 text-rebrand-violet-200 mb-4" weight="fill" />
            <p class="text-slate-700 leading-relaxed mb-6 italic font-rebrand-display text-lg">
              "{{ t.text }}"
            </p>
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-full bg-gradient-to-br from-rebrand-violet to-rebrand-magenta flex items-center justify-center text-white text-sm font-bold">
                {{ t.name.split(' ').map(n => n[0]).join('') }}
              </div>
              <div>
                <div class="text-slate-900 font-medium text-sm">{{ t.name }}</div>
                <div class="text-slate-500 text-xs">{{ t.role }}</div>
              </div>
            </div>
            <div class="flex gap-1 mt-4">
              <PhStar v-for="s in 5" :key="s" class="w-4 h-4 text-rebrand-lime-500" weight="fill" />
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- FAQ Section -->
    <section id="faq" class="py-24 md:py-32 relative">
      <div class="max-w-3xl mx-auto px-6">
        <div class="text-center mb-16">
          <span class="text-rebrand-violet-600 text-sm font-semibold tracking-wider uppercase">Dúvidas</span>
          <h2 class="font-rebrand-display text-4xl md:text-5xl font-bold text-slate-900 mt-3 mb-4">
            Perguntas Frequentes
          </h2>
          <p class="text-slate-600 text-lg">
            Tudo que você precisa saber antes de começar.
          </p>
        </div>

        <div class="space-y-4">
          <div
            v-for="(item, i) in faqItems"
            :key="i"
            class="rounded-2xl border bg-white overflow-hidden transition-all duration-300"
            :class="activeFaq === i ? 'border-rebrand-violet-200 shadow-sm' : 'border-slate-200 hover:border-slate-300'"
          >
            <button
              @click="toggleFaq(i)"
              class="w-full flex items-center justify-between p-6 text-left"
            >
              <span class="font-medium text-slate-900 pr-4">{{ item.question }}</span>
              <PhCaretDown
                class="w-5 h-5 text-slate-400 flex-shrink-0 transition-transform duration-300"
                :class="activeFaq === i ? 'rotate-180' : ''"
              />
            </button>
            <div
              class="overflow-hidden transition-all duration-300"
              :class="activeFaq === i ? 'max-h-96' : 'max-h-0'"
            >
              <p class="px-6 pb-6 text-slate-600 leading-relaxed">{{ item.answer }}</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Final CTA -->
    <section class="relative overflow-hidden py-24 md:py-32 bg-gradient-to-br from-rebrand-sky-50 via-rebrand-violet-50 to-rebrand-magenta-50">
      <img
        src="/images/landing/cta-divider.webp"
        alt=""
        class="absolute top-8 left-1/2 -translate-x-1/2 w-full max-w-3xl opacity-70 pointer-events-none"
      />

      <div class="relative max-w-4xl mx-auto px-6 text-center">
        <h2 class="font-rebrand-display text-4xl md:text-6xl font-bold text-slate-900 mb-6">
          Chega de perder dinheiro
          <span class="bg-gradient-to-r from-rebrand-sky-500 via-rebrand-violet-500 to-rebrand-magenta-500 bg-clip-text text-transparent">
            com planilha.
          </span>
        </h2>
        <p class="text-lg md:text-xl text-slate-600 mb-10 max-w-2xl mx-auto">
          14 dias grátis, sem cartão, sem complicação. Configure em 30 minutos e veja a diferença no primeiro dia.
        </p>
        <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
          <Link
            href="/register"
            class="group inline-flex items-center gap-2 px-10 py-4 text-lg font-semibold text-white rounded-full bg-gradient-to-r from-rebrand-violet to-rebrand-magenta hover:from-rebrand-violet-600 hover:to-rebrand-magenta-600 transition-all shadow-2xl shadow-rebrand-violet-500/30 hover:-translate-y-1"
          >
            Quero testar o Neezor
            <PhArrowRight class="w-5 h-5 group-hover:translate-x-1 transition-transform" />
          </Link>
          <a
            href="#como-funciona"
            class="inline-flex items-center gap-2 px-10 py-4 text-lg font-semibold text-slate-700 rounded-full border border-slate-300 hover:bg-white transition-all"
          >
            Ver Demonstração
          </a>
        </div>
        <div class="mt-8 flex items-center justify-center gap-8 text-slate-500 text-sm flex-wrap">
          <div class="flex items-center gap-2">
            <PhCheckCircle class="w-4 h-4 text-rebrand-teal-500" />
            <span>14 dias grátis</span>
          </div>
          <div class="flex items-center gap-2">
            <PhCheckCircle class="w-4 h-4 text-rebrand-teal-500" />
            <span>Sem cartão</span>
          </div>
          <div class="flex items-center gap-2">
            <PhCheckCircle class="w-4 h-4 text-rebrand-teal-500" />
            <span>Cancelamento fácil</span>
          </div>
        </div>
      </div>
    </section>

    <!-- Footer -->
    <footer class="border-t border-slate-200 py-12 bg-white">
      <div class="max-w-7xl mx-auto px-6">
        <div class="flex flex-col md:flex-row items-center justify-between gap-6">
          <div class="flex items-center gap-3">
            <img src="/images/neezor.svg" alt="Neezor" class="h-9 w-auto" />
            <span class="text-lg font-bold text-slate-900">Neezor</span>
          </div>
          <div class="flex items-center gap-6 text-sm text-slate-500">
            <a href="#faq" class="hover:text-slate-700 transition-colors">Entrar em Contato com a Neezor</a>
          </div>
          <p class="text-sm text-slate-400">&copy; {{ new Date().getFullYear() }} Neezor. Todos os direitos reservados.</p>
        </div>
      </div>
    </footer>
  </div>
</template>

<style scoped>
.animate-fade-in {
  animation: fadeIn 0.8s ease-out forwards;
}

@keyframes fadeIn {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
</style>
