<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { PhArrowRight, PhCalendarCheck, PhUsers, PhChartLineUp, PhCoins, PhScissors, PhCheckCircle, PhStar, PhQuotes, PhCaretDown } from '@phosphor-icons/vue';
import { Link } from '@inertiajs/vue3';

const isScrolled = ref(false);
const jsonLdScript = ref<HTMLScriptElement | null>(null);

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
    'price': '0',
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
// The script is created once in onMounted (above) and removed in
// onUnmounted; the watch ensures that any reactive change to `jsonLd`
// (FAQ items, pricing, schema.org updates) is reflected in the
// structured data the search engine sees, not just the visible HTML.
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
    text: 'Meu faturamento aumentou 23% desde que comecei a usar. Não por mágica — é que finalmente conseguia enxergar os dados e tomar decisão real.',
  },
];

// Features
const features = [
  {
    icon: PhCalendarCheck,
    title: 'Agenda Inteligente',
    description: 'Visualize por dia, profissional ou serviço. Encaixe clientes no instante. Sem confusão nem agendamentos conflitantes.',
    color: 'text-teal-400',
    bg: 'bg-teal-500/10',
  },
  {
    icon: PhUsers,
    title: 'Clientes em Foco',
    description: 'Histórico completo: últimos serviços, preferências, aniversário. Dados organizados para você oferecer um atendimento cada vez melhor.',
    color: 'text-gold-400',
    bg: 'bg-gold-500/10',
  },
  {
    icon: PhCoins,
    title: 'Comissões Corretas',
    description: 'Cadastre o percentual por profissional e pronto. O Neezor calcula quanto cada uma ganhou — sem erro, sem planilha, sem discussão.',
    color: 'text-coral-400',
    bg: 'bg-coral-500/10',
  },
  {
    icon: PhChartLineUp,
    title: 'Lucro Real',
    description: 'Quanto entrou, quanto pagou de comissão, quanto ficou pro salão. Relatórios mensais que mostram se você está crescendo ou só fazendo volume.',
    color: 'text-primary-400',
    bg: 'bg-primary-500/10',
  },
  {
    icon: PhScissors,
    title: 'Serviços e Preços',
    description: 'Catálogo completo com valores, duração e comissão. Atualize preços em um clique. Suas profissionais sempre sabem quanto cobrar.',
    color: 'text-teal-400',
    bg: 'bg-teal-500/10',
  },
  {
    icon: PhArrowRight,
    title: 'Lançamento Rápido',
    description: 'Registre atendimentos em 3 segundos. Ideal para salões movimentados onde cada minuto conta. Sem complicação.',
    color: 'text-gold-400',
    bg: 'bg-gold-500/10',
  },
];

// Steps
const steps = [
  {
    number: '01',
    title: 'Cadastre em 2 minutos',
    description: 'Crie sua conta, adicione seus serviços e profissionais. Não precisa de treinamento — a interface é intuitive.',
  },
  {
    number: '02',
    title: 'Use no dia a dia',
    description: 'Lance atendimentos, abra e feche o caixa, acompanhe a agenda. Tudo no seu ritmo, sem pressão.',
  },
  {
    number: '03',
    title: 'Veja seu lucro crescer',
    description: 'Sem planilhas, sem erro de comissão, sem perda de dados. Tome decisões com informação real.',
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
  </Head>

  <div class="min-h-screen bg-gradient-to-b from-[#020617] via-[#0b1220] to-[#020617] text-slate-100 overflow-x-hidden font-['Figtree']">
    <!-- Navbar -->
    <nav
      class="fixed top-0 left-0 right-0 z-50 transition-all duration-300"
      :class="isScrolled ? 'bg-slate-950/80 backdrop-blur-xl border-b border-white/5 py-3' : 'bg-transparent py-5'"
    >
      <div class="max-w-7xl mx-auto px-6 flex items-center justify-between">
        <div class="flex items-center gap-3">
          <img src="/images/neezor.svg" alt="Neezor" class="h-10 w-auto" />
          <span class="text-xl font-bold tracking-tight text-white">Neezor</span>
        </div>
        <div class="hidden md:flex items-center gap-8 text-sm font-medium text-slate-300">
          <a href="#recursos" class="hover:text-gold-400 transition-colors">Recursos</a>
          <a href="#como-funciona" class="hover:text-gold-400 transition-colors">Como Funciona</a>
          <a href="#depoimentos" class="hover:text-gold-400 transition-colors">Depoimentos</a>
          <a href="#faq" class="hover:text-gold-400 transition-colors">FAQ</a>
        </div>
        <div class="flex items-center gap-3">
          <Link
            href="/login"
            class="hidden sm:inline-flex text-sm font-medium text-slate-300 hover:text-white transition-colors"
          >
            Entrar
          </Link>
          <Link
            href="/register"
            class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-semibold text-white rounded-full bg-gradient-to-r from-primary to-coral hover:from-primary-400 hover:to-coral-400 transition-all shadow-lg shadow-primary-500/25 hover:shadow-primary-500/40 hover:-translate-y-0.5"
          >
            Começar Grátis
            <PhArrowRight class="w-4 h-4" />
          </Link>
        </div>
      </div>
    </nav>

    <!-- Hero Section -->
    <section class="relative pt-32 pb-20 md:pt-48 md:pb-32 overflow-hidden">
      <!-- Background blobs -->
      <div class="absolute inset-0 overflow-hidden pointer-events-none">
        <div class="absolute -top-40 -right-40 w-[600px] h-[600px] rounded-full bg-primary-500/10 blur-[120px]" />
        <div class="absolute top-20 -left-20 w-[500px] h-[500px] rounded-full bg-gold-500/10 blur-[100px]" />
        <div class="absolute bottom-0 right-1/4 w-[400px] h-[400px] rounded-full bg-coral-500/5 blur-[100px]" />
      </div>

      <div class="relative max-w-7xl mx-auto px-6">
        <div class="max-w-4xl mx-auto text-center">
          <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/5 border border-white/10 text-sm text-primary-300 mb-8 animate-fade-in">
            <span class="relative flex h-2 w-2">
              <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-coral-400 opacity-75"></span>
              <span class="relative inline-flex rounded-full h-2 w-2 bg-coral-500"></span>
            </span>
            Novo — Teste grátis por 14 dias
          </div>

          <h1 class="font-['Playfair_Display'] text-5xl md:text-7xl lg:text-8xl font-bold leading-[1.1] tracking-tight mb-8">
            <span class="text-white">
              Gestão completa
            </span>
            <br />
            <span class="bg-gradient-to-r from-primary-300 via-gold to-coral-400 bg-clip-text text-transparent">
              sem complicação.
            </span>
          </h1>

          <p class="text-lg md:text-xl text-slate-400 max-w-2xl mx-auto mb-10 leading-relaxed">
            Agenda, caixa, comissões e clientes — sem planilhas, sem erro, sem dor de cabeça.
            A ferramenta que salões inteligentes escolhem para crescer.
          </p>

          <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
            <Link
              href="/register"
              class="group inline-flex items-center gap-2 px-8 py-4 text-base font-semibold text-white rounded-full bg-gradient-to-r from-primary to-coral hover:from-primary-400 hover:to-coral-400 transition-all shadow-xl shadow-primary-500/25 hover:shadow-primary-500/50 hover:-translate-y-1"
            >
              Começar Grátis
              <PhArrowRight class="w-5 h-5 group-hover:translate-x-1 transition-transform" />
            </Link>
            <a
              href="#como-funciona"
              class="inline-flex items-center gap-2 px-8 py-4 text-base font-semibold text-slate-300 rounded-full border border-white/10 hover:border-white/20 hover:bg-white/5 transition-all"
            >
              Ver Como Funciona
            </a>
          </div>

          <div class="mt-16 flex items-center justify-center gap-8 text-slate-500 text-sm">
            <div class="flex items-center gap-2">
              <PhCheckCircle class="w-4 h-4 text-teal-400" />
              <span>Sem cartão</span>
            </div>
            <div class="flex items-center gap-2">
              <PhCheckCircle class="w-4 h-4 text-teal-400" />
              <span>Setup em 2 min</span>
            </div>
            <div class="flex items-center gap-2">
              <PhCheckCircle class="w-4 h-4 text-teal-400" />
              <span>Cancele quando quiser</span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Stats Band -->
    <section class="relative border-y border-white/5 bg-gradient-to-b from-white/[0.03] via-white/[0.01] to-transparent">
      <div class="max-w-7xl mx-auto px-6 py-12">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-8 text-center">
          <div>
            <div class="font-['Playfair_Display'] text-3xl md:text-4xl font-bold bg-gradient-to-r from-primary-400 to-gold bg-clip-text text-transparent">500+</div>
            <div class="text-sm text-slate-400 mt-1">Salões ativos</div>
          </div>
          <div>
            <div class="font-['Playfair_Display'] text-3xl md:text-4xl font-bold bg-gradient-to-r from-gold to-coral-400 bg-clip-text text-transparent">50k+</div>
            <div class="text-sm text-slate-400 mt-1">Atendimentos/mês</div>
          </div>
          <div>
            <div class="font-['Playfair_Display'] text-3xl md:text-4xl font-bold bg-gradient-to-r from-teal-400 to-primary bg-clip-text text-transparent">4.9</div>
            <div class="text-sm text-slate-400 mt-1">Nota média</div>
          </div>
          <div>
            <div class="font-['Playfair_Display'] text-3xl md:text-4xl font-bold bg-gradient-to-r from-gold to-teal-400 bg-clip-text text-transparent">98%</div>
            <div class="text-sm text-slate-400 mt-1">Recomendam</div>
          </div>
        </div>
      </div>
    </section>

    <!-- Features Section -->
    <section id="recursos" class="py-24 md:py-32 relative">
      <div class="absolute top-1/2 left-0 w-[300px] h-[300px] rounded-full bg-gold-500/5 blur-[120px] pointer-events-none" />
      
      <div class="max-w-7xl mx-auto px-6 relative">
        <div class="text-center max-w-2xl mx-auto mb-16">
          <span class="text-gold-400 text-sm font-semibold tracking-wider uppercase">Recursos</span>
          <h2 class="font-['Playfair_Display'] text-4xl md:text-5xl font-bold text-white mt-3 mb-4">
            Tudo que seu salão precisa
          </h2>
          <p class="text-slate-400 text-lg">
            Ferramentas pensadas para o dia a dia de quem vive a beleza. Simples, rápido e bonito.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          <div
            v-for="(feature, i) in features"
            :key="i"
            class="group relative p-8 rounded-3xl bg-slate-900/40 border border-white/5 hover:border-white/10 hover:bg-slate-900/60 transition-all duration-300 hover:-translate-y-1"
          >
            <div class="w-12 h-12 rounded-2xl flex items-center justify-center mb-6" :class="feature.bg">
              <component :is="feature.icon" class="w-6 h-6" :class="feature.color" weight="duotone" />
            </div>
            <h3 class="text-xl font-semibold text-white mb-3">{{ feature.title }}</h3>
            <p class="text-slate-400 leading-relaxed">{{ feature.description }}</p>
            <div class="absolute inset-0 rounded-3xl bg-gradient-to-br from-white/5 to-transparent opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none" />
          </div>
        </div>
      </div>
    </section>

    <!-- How it Works -->
    <section id="como-funciona" class="py-24 md:py-32 relative overflow-hidden">
      <div class="absolute top-0 right-0 w-[400px] h-[400px] rounded-full bg-primary-500/5 blur-[120px] pointer-events-none" />
      
      <div class="max-w-7xl mx-auto px-6 relative">
        <div class="text-center max-w-2xl mx-auto mb-20">
          <span class="text-gold-400 text-sm font-semibold tracking-wider uppercase">Como Funciona</span>
          <h2 class="font-['Playfair_Display'] text-4xl md:text-5xl font-bold text-white mt-3 mb-4">
            Comece em 3 passos
          </h2>
          <p class="text-slate-400 text-lg">
            Deixe a planilha de lado. O Neezor foi feito por quem entende a rotina de um salão de beleza.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 md:gap-12 relative">
          <!-- Connecting line for desktop -->
          <div class="hidden md:block absolute top-24 left-[16%] right-[16%] h-px bg-gradient-to-r from-primary-500/30 via-gold-500/30 to-coral-500/30" />

          <div
            v-for="(step, i) in steps"
            :key="i"
            class="relative text-center"
          >
            <div class="relative inline-flex items-center justify-center w-20 h-20 rounded-3xl bg-slate-900 border border-white/10 mb-6 z-10">
              <span class="font-['Playfair_Display'] text-2xl font-bold bg-gradient-to-br from-primary-400 to-gold bg-clip-text text-transparent">{{ step.number }}</span>
              <div class="absolute inset-0 rounded-3xl bg-gradient-to-br from-primary-500/10 to-gold-500/10 opacity-0 hover:opacity-100 transition-opacity" />
            </div>
            <h3 class="text-xl font-semibold text-white mb-3">{{ step.title }}</h3>
            <p class="text-slate-400 leading-relaxed max-w-xs mx-auto">{{ step.description }}</p>
          </div>
        </div>
      </div>
    </section>

    <!-- Testimonials -->
    <section id="depoimentos" class="py-24 md:py-32 relative border-y border-white/5 bg-gradient-to-b from-white/[0.03] via-white/[0.01] to-transparent">
      <div class="absolute bottom-0 left-1/4 w-[300px] h-[300px] rounded-full bg-coral-500/5 blur-[120px] pointer-events-none" />
      
      <div class="max-w-7xl mx-auto px-6 relative">
        <div class="text-center max-w-2xl mx-auto mb-16">
          <span class="text-gold-400 text-sm font-semibold tracking-wider uppercase">Depoimentos</span>
          <h2 class="font-['Playfair_Display'] text-4xl md:text-5xl font-bold text-white mt-3 mb-4">
            O que dizem nossas clientes
          </h2>
          <p class="text-slate-400 text-lg">
            Salões de todos os tamanhos estão economizando horas de trabalho manual e aumentando o lucro com o Neezor.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div
            v-for="(t, i) in testimonials"
            :key="i"
            class="relative p-8 rounded-3xl bg-slate-900/40 border border-white/5 hover:border-white/10 transition-all duration-300 hover:-translate-y-1"
          >
            <PhQuotes class="w-8 h-8 text-gold-500/30 mb-4" weight="fill" />
            <p class="text-slate-300 leading-relaxed mb-6 italic font-['Playfair_Display'] text-lg">
              "{{ t.text }}"
            </p>
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-full bg-gradient-to-br from-primary-500 to-coral-500 flex items-center justify-center text-white text-sm font-bold">
                {{ t.name.split(' ').map(n => n[0]).join('') }}
              </div>
              <div>
                <div class="text-white font-medium text-sm">{{ t.name }}</div>
                <div class="text-slate-500 text-xs">{{ t.role }}</div>
              </div>
            </div>
            <div class="flex gap-1 mt-4">
              <PhStar v-for="s in 5" :key="s" class="w-4 h-4 text-gold-400" weight="fill" />
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- FAQ Section -->
    <section id="faq" class="py-24 md:py-32 relative">
      <div class="max-w-3xl mx-auto px-6">
        <div class="text-center mb-16">
          <span class="text-gold-400 text-sm font-semibold tracking-wider uppercase">Dúvidas</span>
          <h2 class="font-['Playfair_Display'] text-4xl md:text-5xl font-bold text-white mt-3 mb-4">
            Perguntas Frequentes
          </h2>
          <p class="text-slate-400 text-lg">
            Tudo que você precisa saber antes de começar.
          </p>
        </div>

        <div class="space-y-4">
          <div
            v-for="(item, i) in faqItems"
            :key="i"
            class="rounded-2xl border border-white/5 bg-slate-900/40 overflow-hidden transition-all duration-300"
            :class="activeFaq === i ? 'border-white/10 bg-slate-900/60' : 'hover:border-white/10'"
          >
            <button
              @click="toggleFaq(i)"
              class="w-full flex items-center justify-between p-6 text-left"
            >
              <span class="font-medium text-white pr-4">{{ item.question }}</span>
              <PhCaretDown
                class="w-5 h-5 text-slate-400 flex-shrink-0 transition-transform duration-300"
                :class="activeFaq === i ? 'rotate-180' : ''"
              />
            </button>
            <div
              class="overflow-hidden transition-all duration-300"
              :class="activeFaq === i ? 'max-h-96' : 'max-h-0'"
            >
              <p class="px-6 pb-6 text-slate-400 leading-relaxed">{{ item.answer }}</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Final CTA -->
    <section class="py-24 md:py-32 relative overflow-hidden">
      <div class="absolute inset-0 bg-gradient-to-br from-primary-500/10 via-gold-500/10 to-coral-500/10 pointer-events-none" />
      <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] rounded-full bg-primary-500/10 blur-[120px] pointer-events-none" />
      
      <div class="relative max-w-4xl mx-auto px-6 text-center">
        <h2 class="font-['Playfair_Display'] text-4xl md:text-6xl font-bold text-white mb-6">
          Chega de perder dinheiro
          <span class="bg-gradient-to-r from-primary-300 via-gold to-coral-400 bg-clip-text text-transparent">
            com planilha.
          </span>
        </h2>
        <p class="text-lg md:text-xl text-slate-400 mb-10 max-w-2xl mx-auto">
          Salões que usam o Neezor economizam 10 horas por mês em trabalho manual e aumentam o lucro em média 18%. 
          Sua concorrente já está usando.
        </p>
        <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
          <Link
            href="/register"
            class="group inline-flex items-center gap-2 px-10 py-4 text-lg font-semibold text-white rounded-full bg-gradient-to-r from-primary to-coral hover:from-primary-400 hover:to-coral-400 transition-all shadow-2xl shadow-primary-500/30 hover:shadow-primary-500/60 hover:-translate-y-1"
          >
            Começar Agora — É Grátis
            <PhArrowRight class="w-5 h-5 group-hover:translate-x-1 transition-transform" />
          </Link>
        </div>
        <div class="mt-8 flex items-center justify-center gap-8 text-slate-500 text-sm">
          <div class="flex items-center gap-2">
            <PhCheckCircle class="w-4 h-4 text-teal-400" />
            <span>14 dias grátis</span>
          </div>
          <div class="flex items-center gap-2">
            <PhCheckCircle class="w-4 h-4 text-teal-400" />
            <span>Sem cartão</span>
          </div>
          <div class="flex items-center gap-2">
            <PhCheckCircle class="w-4 h-4 text-teal-400" />
            <span>Cancelamento fácil</span>
          </div>
        </div>
      </div>
    </section>

    <!-- Footer -->
    <footer class="border-t border-white/5 py-12 bg-transparent">
      <div class="max-w-7xl mx-auto px-6">
        <div class="flex flex-col md:flex-row items-center justify-between gap-6">
          <div class="flex items-center gap-3">
            <img src="/images/neezor.svg" alt="Neezor" class="h-9 w-auto" />
            <span class="text-lg font-bold text-white">Neezor</span>
          </div>
          <div class="flex items-center gap-6 text-sm text-slate-500">
            <a href="#" class="hover:text-slate-300 transition-colors">Contato</a>
          </div>
          <p class="text-sm text-slate-600">&copy; {{ new Date().getFullYear() }} Neezor. Todos os direitos reservados.</p>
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