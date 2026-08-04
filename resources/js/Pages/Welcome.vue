<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';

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

const featuredPlan = computed<Plan | null>(() => props.plans[0] ?? null);

const featuredPrice = computed(() => {
  if (!featuredPlan.value) return { integer: '0', cents: '00' };
  const [integer, cents] = (featuredPlan.value.price_cents / 100).toFixed(2).split('.');
  return { integer, cents };
});

// SEO + Schema
const jsonLdScript = ref<HTMLScriptElement | null>(null);

const cheapestPlanPrice = computed(() => {
  if (!props.plans.length) return '0';
  return (props.plans[0].price_cents / 100).toFixed(2);
});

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
}));

onMounted(() => {
  const script = document.createElement('script');
  script.type = 'application/ld+json';
  script.textContent = JSON.stringify(jsonLd.value);
  document.head.appendChild(script);
  jsonLdScript.value = script;
});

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

// Header scroll state
const isScrolled = ref(false);
function handleScroll() {
  isScrolled.value = window.scrollY > 40;
}

onMounted(() => {
  handleScroll();
  window.addEventListener('scroll', handleScroll, { passive: true });
});

onUnmounted(() => {
  window.removeEventListener('scroll', handleScroll);
});

// Mobile nav
const mobileNavOpen = ref(false);
function closeMobileNav() {
  mobileNavOpen.value = false;
}

// Smooth-scroll to in-page sections without pushing a #hash into the URL
function scrollToSection(event: MouseEvent, id: string) {
  event.preventDefault();
  closeMobileNav();
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// FAQ accordion
const activeFaq = ref<number | null>(null);
function toggleFaq(index: number) {
  activeFaq.value = activeFaq.value === index ? null : index;
}

const faqItems = [
  {
    question: 'Quanto tempo leva para começar?',
    answer: 'Menos de 30 minutos. Você cria sua conta, cadastra seus serviços e profissionais e já pode compartilhar seu link de agendamento.',
  },
  {
    question: 'Preciso pagar para testar?',
    answer: 'Não. O teste é totalmente gratuito e não pede cartão de crédito. Você só paga se decidir continuar.',
  },
  {
    question: 'O Neezor calcula as comissões automaticamente?',
    answer: 'Sim. Basta cadastrar o percentual de cada profissional e o sistema calcula tudo sozinho a cada atendimento lançado.',
  },
  {
    question: 'Funciona no celular?',
    answer: 'Sim, o Neezor funciona direto no navegador do seu celular, tablet ou computador — sem precisar instalar nada.',
  },
  {
    question: 'Meus dados estão seguros?',
    answer: 'Sim. Seus dados e os de seus clientes ficam armazenados com criptografia e backups automáticos diários.',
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

    <link rel="preconnect" href="https://fonts.bunny.net" />
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700&display=swap" rel="stylesheet" />
    <link href="https://fonts.bunny.net/css?family=gabarito:600,700,800,900&display=swap" rel="stylesheet" />
    <link href="https://fonts.bunny.net/css?family=chivo-mono:500,600,700&display=swap" rel="stylesheet" />
  </Head>

  <div class="lp-root">
    <!-- ================= HEADER ================= -->
    <header class="site-header" :class="{ scrolled: isScrolled }">
      <div class="container header-inner">
        <a href="#inicio" class="logo" @click="scrollToSection($event, 'inicio')">
          <img src="/images/landing/logo-header.webp" alt="Neezor" class="logo-mark" />
          <span class="logo-text">
            <strong>Neezor</strong>
            <small>Gestão para Salão de Estética e Beleza</small>
          </span>
        </a>

        <nav class="main-nav" :class="{ open: mobileNavOpen }">
          <a href="#inicio" @click="scrollToSection($event, 'inicio')">Início</a>
          <a href="#recursos" @click="scrollToSection($event, 'recursos')">Recursos</a>
          <a href="#passos" @click="scrollToSection($event, 'passos')">Como funciona</a>
          <a href="#faq" @click="scrollToSection($event, 'faq')">Perguntas Frequentes</a>
          <a href="#contato" @click="scrollToSection($event, 'contato')">Contato</a>
        </nav>

        <div class="header-actions">
          <Link v-if="canLogin" href="/login" class="link-enter">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" /><polyline points="10 17 15 12 10 7" /><line x1="15" y1="12" x2="3" y2="12" /></svg>
            <span>Entrar</span>
          </Link>
          <Link v-if="canRegister" href="/register" class="btn btn-gold btn-sm">
            Começar Grátis
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12" /><polyline points="12 5 19 12 12 19" /></svg>
          </Link>
          <button class="nav-toggle" :class="{ active: mobileNavOpen }" aria-label="Abrir menu" @click="mobileNavOpen = !mobileNavOpen">
            <span></span><span></span><span></span>
          </button>
        </div>
      </div>
    </header>

    <!-- ================= HERO ================= -->
    <section class="hero" id="inicio">
      <div class="container hero-inner">
        <div class="hero-copy">
          <span class="badge badge-outline">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="6" /></svg>
            Teste grátis por {{ featuredPlan?.trial_days ?? 14 }} dias
          </span>
          <h1>Gerencie seu salão com <span class="text-gradient">inteligência</span> e elegância</h1>
          <p class="hero-text">Agendamentos automáticos, controle de comissões e relatórios financeiros, tudo em um só lugar. O sistema que salões de beleza brasileiros escolhem para crescer.</p>
          <div class="hero-actions">
            <Link href="/register" class="btn btn-gold">
              Começar agora
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12" /><polyline points="12 5 19 12 12 19" /></svg>
            </Link>
            <a href="#recursos" class="btn btn-outline" @click="scrollToSection($event, 'recursos')">
              Ver Detalhes
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1" /><rect x="14" y="3" width="7" height="7" rx="1" /><rect x="14" y="14" width="7" height="7" rx="1" /><rect x="3" y="14" width="7" height="7" rx="1" /></svg>
            </a>
          </div>
        </div>

        <div class="hero-visual">
          <div class="glow-ring"></div>
          <img src="/images/landing/demo-sistema.webp" alt="Painel do sistema Neezor em laptop e celular" class="demo-image" />
        </div>
      </div>

      <div class="scroll-indicator">
        <svg class="mouse-scroll" width="26" height="42" viewBox="0 0 26 42" fill="none">
          <rect x="1.5" y="1.5" width="23" height="39" rx="11.5" stroke="currentColor" stroke-width="1.6" />
          <circle class="mouse-wheel" cx="13" cy="12" r="2.4" fill="currentColor" />
        </svg>
      </div>
    </section>

    <!-- ================= FEATURES ================= -->
    <section class="features" id="recursos">
      <div class="container">
        <div class="section-head">
          <div>
            <h2>Tudo que seu <span class="text-highlight">salão</span><br /> precisa para crescer</h2>
          </div>
          <div>
            <p class="section-sub">Do agendamento ao fechamento de caixa. O Neezor centraliza a operação completa do seu negócio de beleza.</p>
            <p class="dashed-line"></p>
          </div>
          <div class="seal">
            <svg viewBox="0 0 120 120" width="100" height="100">
              <circle cx="60" cy="60" r="52" fill="none" stroke="#d9a441" stroke-width="2" stroke-dasharray="4 3" />
              <circle cx="60" cy="60" r="44" fill="none" stroke="#d9a441" stroke-width="1.5" />
              <path id="sealCircle" fill="none" d="M 60,60 m -34,0 a 34,34 0 1,1 68,0 a 34,34 0 1,1 -68,0" />
              <text font-family="'DM Sans', sans-serif" font-size="8.3" letter-spacing="2" fill="#b8862c" font-weight="700">
                <textPath href="#sealCircle" startOffset="2%">QUALIDADE • NEEZOR • GARANTIA •</textPath>
              </text>
              <path d="M52 58 L58 64 L70 50" stroke="#b8862c" stroke-width="3.5" fill="none" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </div>
        </div>

        <div class="feature-grid">
          <div class="feature-card">
            <div class="feature-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" /><line x1="16" y1="2" x2="16" y2="6" /><line x1="8" y1="2" x2="8" y2="6" /><line x1="3" y1="10" x2="21" y2="10" /></svg>
            </div>
            <h3>Agenda Inteligente</h3>
            <p>Visualize por dia, semana ou profissional. Encaixe clientes na hora. Sem conflitos de horário.</p>
          </div>

          <div class="feature-card">
            <div class="feature-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" /></svg>
            </div>
            <h3>Clientes em Foco</h3>
            <p>Histórico completo, últimos serviços, preferências e aniversário. Ofereça um atendimento cada vez mais personalizado.</p>
          </div>

          <div class="feature-card">
            <div class="feature-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22" /><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" /></svg>
            </div>
            <h3>Comissões Corretas</h3>
            <p>Cadastre o percentual por profissional e pronto. O Neezor calcula automaticamente, sem erro, sem planilha, sem discussão.</p>
          </div>

          <div class="feature-card">
            <div class="feature-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10" /><polyline points="12 6 12 12 16 14" /></svg>
            </div>
            <h3>Lucro Real</h3>
            <p>Quanto entrou, quanto foi em comissão, quanto ficou pro salão. Relatórios mensais claros para você crescer de verdade.</p>
          </div>

          <div class="feature-card">
            <div class="feature-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41 11 3.83a2 2 0 0 0-1.41-.58H4a2 2 0 0 0-2 2v5.59a2 2 0 0 0 .59 1.41l9.58 9.58a2 2 0 0 0 2.83 0l6.59-6.59a2 2 0 0 0 0-2.83Z" /><circle cx="7.5" cy="7.5" r="1.5" /></svg>
            </div>
            <h3>Catálogo de Serviços</h3>
            <p>Cadastre os seus serviços com valor, duração e comissão. Atualize preços em um clique apenas.</p>
          </div>

          <div class="feature-card">
            <div class="feature-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2" /></svg>
            </div>
            <h3>Lançamento em 3 Segundos</h3>
            <p>Registre atendimentos rapidamente. Ideal para salões movimentados onde cada minuto é precioso.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= STEPS ================= -->
    <section class="steps" id="passos">
      <div class="container">
        <div class="steps-head">
          <h2>Comece em <span class="text-highlight">quatro etapas</span> simples</h2>
          <p>Deixe a planilha de lado. O Neezor foi feito por quem entende a rotina de um salão.</p>
        </div>

        <div class="steps-grid">
          <div class="steps-visual">
            <img src="/images/landing/mobile.webp" alt="Telas do aplicativo Neezor em dois celulares" class="steps-image" />
          </div>

          <ol class="steps-list">
            <li>
              <span class="step-num">01</span>
              <div class="step-content">
                <h3>Crie sua conta e personalize</h3>
                <p>Cadastre o salão, seus serviços, preços e profissionais. Escolha as cores e adicione o logo — o sistema já fica com a cara do seu negócio.</p>
              </div>
            </li>
            <li>
              <span class="step-num">02</span>
              <div class="step-content">
                <h3>Compartilhe seu link de agendamento</h3>
                <p>Cole o link no Instagram, WhatsApp ou no seu site. Clientes agendam sozinhos, 24 horas por dia, sem depender de você responder.</p>
              </div>
            </li>
            <li>
              <span class="step-num">03</span>
              <div class="step-content">
                <h3>Automatize lembretes e cobranças</h3>
                <p>Configure os lembretes automáticos e aceite pagamentos online. O sistema reduz faltas e garante que você receba pelo que entregou.</p>
              </div>
            </li>
            <li>
              <span class="step-num">04</span>
              <div class="step-content">
                <h3>Acompanhe e escale</h3>
                <p>Com os dashboards e relatórios, entenda o que funciona no seu negócio e tome decisões mais inteligentes para crescer.</p>
              </div>
            </li>
          </ol>
        </div>
      </div>
    </section>

    <!-- ================= PRICING / CTA ================= -->
    <section class="pricing" id="comecar">
      <div class="container pricing-inner">
        <div class="pricing-copy">
          <span class="badge badge-outline">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="6" /></svg>
            Teste gratuitamente
          </span>
          <h2>Invista no seu crescimento,<br /><span class="text-highlight-color">sem surpresas</span></h2>
          <p>Menos planilha, mais tempo para cuidar dos seus clientes. Comece com o plano {{ featuredPlan?.name ?? 'inicial' }} e cresça sem trocar de sistema.</p>
        </div>

        <div v-if="featuredPlan" class="pricing-card">
          <span class="pricing-tick pricing-tick--top"></span>

          <div class="pricing-card-head">
            <img src="/images/landing/logo-header.webp" alt="Neezor" class="pricing-logo" />
            <span class="logo-text">
              <strong>Neezor</strong>
              <small>Gestão para Salão de Estética e Beleza</small>
            </span>
          </div>

          <hr class="pricing-divider" />

          <div class="pricing-value">
            <sup>R$</sup><span>{{ featuredPrice.integer }}</span><sub>,{{ featuredPrice.cents }} /mês</sub>
          </div>

          <Link href="/register" class="btn btn-start-use pricing-cta">
            Testar por {{ featuredPlan.trial_days }} dias
            <span class="btn-icon-circle">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12" /><polyline points="12 5 19 12 12 19" /></svg>
            </span>
          </Link>

          <hr class="pricing-divider" />

          <p v-if="featuredPlan.max_professionals" class="pricing-fine">
            Plano {{ featuredPlan.name }} — válido para até {{ featuredPlan.max_professionals }} profissionais.
          </p>

          <span class="pricing-tick pricing-tick--bottom"></span>
        </div>
      </div>
    </section>

    <!-- ================= FAQ ================= -->
    <section class="faq" id="faq">
      <div class="container">
        <h2>Perguntas <span class="text-highlight">Frequentes</span></h2>

        <div class="faq-list">
          <div v-for="(item, i) in faqItems" :key="i" class="faq-item" :class="{ open: activeFaq === i }">
            <button class="faq-question" @click="toggleFaq(i)">
              {{ item.question }}
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6" /></svg>
            </button>
            <div class="faq-answer">
              <p>{{ item.answer }}</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= FINAL CTA ================= -->
    <section class="final-cta" id="contato">
      <div class="container">
        <span class="badge badge-outline">
          <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="6" /></svg>
          Comece hoje mesmo
        </span>
        <h2>Chega de perder dinheiro<br /><span class="text-gold">com planilha</span></h2>
        <p>{{ featuredPlan?.trial_days ?? 14 }} dias grátis, sem cartão, sem complicação. Configure em 30 minutos e veja a diferença no primeiro dia.</p>
        <div class="hero-actions center">
          <Link href="/register" class="btn btn-gold">
            Quero testar o Neezor
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12" /><polyline points="12 5 19 12 12 19" /></svg>
          </Link>
        </div>

        <footer class="site-footer">
          <div class="footer-brand">
            <img src="/images/landing/logo-header.webp" alt="Neezor" class="footer-logo" />
            <span>Neezor</span>
          </div>
          <p>Entrar em Contato com a Neezor</p>
          <p>&copy; {{ new Date().getFullYear() }} Neezor. Todos os direitos reservados.</p>
        </footer>
      </div>
    </section>
  </div>
</template>

<style scoped>
/* ===================== VARIABLES ===================== */
.lp-root {
  --dark: #0c2622;
  --dark-2: #123832;
  --dark-3: #163f38;
  --gold: #d9a441;
  --gold-light: #e8c574;
  --gold-dark: #b8862c;
  --teal: #2f8f78;
  --teal-light: #e6f3f0;
  --text-dark: #123832;
  --text-muted: #5c7b76;
  --text-muted-light: rgba(255, 255, 255, 0.7);
  --bg-faq: #eaf3f4;
  --white: #ffffff;
  --border-light: #e3ede9;
  --radius: 14px;
  --radius-lg: 24px;
  --shadow-soft: 0 20px 45px -20px rgba(12, 38, 34, 0.25);
  --font-head: 'Gabarito', sans-serif;
  --font-body: 'DM Sans', sans-serif;
  --font-mono: 'Chivo Mono', monospace;
}

.lp-root,
.lp-root *,
.lp-root *::before,
.lp-root *::after {
  box-sizing: border-box;
  margin: 0;
  padding: 0;
}

.lp-root {
  font-family: var(--font-body);
  color: var(--text-dark);
  background: var(--white);
  line-height: 1.55;
  -webkit-font-smoothing: antialiased;
  overflow-x: hidden;
}

.lp-root :deep(section[id]) {
  scroll-margin-top: 90px;
}

.lp-root h1,
.lp-root h2,
.lp-root h3 {
  font-family: var(--font-head);
  font-weight: 700;
  color: var(--text-dark);
  line-height: 1.15;
}

.lp-root img {
  max-width: 100%;
  display: block;
}

.container {
  width: 100%;
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 24px;
}

.text-gold {
  color: var(--gold-light);
}

.text-teal {
  color: var(--teal);
}

/* ===================== BUTTONS ===================== */
.btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-family: var(--font-body);
  font-weight: 700;
  font-size: 0.95rem;
  padding: 14px 26px;
  border-radius: 999px;
  border: none;
  cursor: pointer;
  text-decoration: none;
  transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
  white-space: nowrap;
}

.btn svg {
  flex-shrink: 0;
}

.btn-gold {
  background: linear-gradient(135deg, var(--gold-light), var(--gold));
  color: var(--dark);
  box-shadow: 0 12px 24px -10px rgba(217, 164, 65, 0.55);
}

.btn-gold:hover {
  transform: translateY(-2px);
  box-shadow: 0 16px 28px -10px rgba(217, 164, 65, 0.65);
}

.btn-outline {
  background: transparent;
  color: inherit;
  border: 1.5px solid currentColor;
  opacity: 0.9;
}

.btn-outline:hover {
  opacity: 1;
  transform: translateY(-2px);
}

.btn-sm {
  padding: 10px 20px;
  font-size: 0.85rem;
}

.btn-start-use {
  background: linear-gradient(135deg, #0d5458, #0f6e73) !important;
  border-radius: 99px !important;
  padding: 10px 10px 10px 30px !important;
  display: flex !important;
  align-items: center !important;
  border: none !important;
  overflow: hidden !important;
}

.badge {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  padding: 8px 16px;
  border-radius: 999px;
  margin-bottom: 22px;
}

.badge-outline {
  border: 1px solid rgba(217, 164, 65, 0.5);
  color: var(--gold-light);
}

.badge svg {
  color: var(--gold);
}

/* ===================== HEADER ===================== */
.site-header {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 100;
  background: transparent;
  border-bottom: 1px solid transparent;
  transition: background 0.3s ease, border-color 0.3s ease, backdrop-filter 0.3s ease;
}

.site-header.scrolled {
  background: rgba(12, 38, 34, 0.9);
  backdrop-filter: blur(10px);
  border-bottom: 1px solid rgba(255, 255, 255, 0.06);
}

.header-inner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  height: 84px;
  gap: 24px;
}

.logo {
  display: flex;
  align-items: center;
  gap: 12px;
  text-decoration: none;
  flex-shrink: 0;
}

.logo-mark {
  width: 40px;
  height: 40px;
}

.logo-text {
  display: flex;
  flex-direction: column;
  line-height: 1.2;
}

.logo-text strong {
  font-family: var(--font-head);
  font-size: 1.15rem;
  color: var(--white);
  font-weight: 700;
}

.logo-text small {
  font-size: 0.62rem;
  color: var(--text-muted-light);
  font-weight: 500;
  letter-spacing: 0.01em;
}

.main-nav {
  display: flex;
  align-items: center;
  gap: 34px;
}

.main-nav a {
  color: rgba(255, 255, 255, 0.82);
  text-decoration: none;
  font-size: 0.9rem;
  font-weight: 500;
  transition: color 0.2s ease;
  position: relative;
}

.main-nav a:hover {
  color: var(--gold-light);
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 22px;
}

.link-enter {
  display: flex;
  align-items: center;
  gap: 6px;
  color: rgba(255, 255, 255, 0.82);
  text-decoration: none;
  font-size: 0.9rem;
  font-weight: 600;
}

.link-enter:hover {
  color: var(--white);
}

.nav-toggle {
  display: none;
  flex-direction: column;
  justify-content: center;
  gap: 5px;
  width: 34px;
  height: 34px;
  background: none;
  border: none;
  cursor: pointer;
}

.nav-toggle span {
  display: block;
  height: 2px;
  background: var(--white);
  border-radius: 2px;
  transition: transform 0.2s ease, opacity 0.2s ease;
}

/* ===================== HERO ===================== */
.hero {
  position: relative;
  background: radial-gradient(120% 140% at 15% 0%, #163f38 0%, #0c2622 55%, #081a17 100%);
  padding: 110px 0 90px;
  overflow: hidden;
  min-height: 100vh;
  min-height: 100svh;
  display: flex;
  flex-direction: column;
  justify-content: center;
}

.hero-inner {
  display: grid;
  grid-template-columns: 1fr 1fr;
  align-items: center;
  gap: 32px;
  width: 100%;
}

.hero-copy h1 {
  font-size: clamp(2.2rem, 4.2vw, 4rem);
  color: var(--white);
  margin-bottom: 22px;
}

.hero-copy h1 .text-gradient {
  background: linear-gradient(90deg, #5cc8ce, #c9a654) !important;
  -webkit-background-clip: text !important;
  background-clip: text !important;
  -webkit-text-fill-color: transparent !important;
  color: transparent !important;
  filter: drop-shadow(0px 0px 8px rgba(92, 200, 206, 0.6)) !important;
  display: inline-block !important;
}

.hero-text {
  color: var(--text-muted-light);
  font-size: 1.02rem;
  max-width: 460px;
  margin-bottom: 34px;
}

.hero-actions {
  display: flex;
  gap: 16px;
  flex-wrap: wrap;
  color: var(--white);
}

.hero-actions.center {
  justify-content: center;
}

.hero-visual {
  position: relative;
  display: flex;
  justify-content: center;
  align-items: center;
  min-height: 420px;
}

.glow-ring {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  width: 560px;
  height: 560px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(217, 164, 65, 0.2) 0%, rgba(217, 164, 65, 0) 70%);
  z-index: 0;
}

.demo-image {
  position: relative;
  z-index: 1;
  width: min(760px, 130%);
  max-width: none;
  filter: drop-shadow(0 30px 50px rgba(0, 0, 0, 0.35));
}

.scroll-indicator {
  position: absolute;
  left: 50%;
  bottom: 32px;
  transform: translateX(-50%);
  display: flex;
  justify-content: center;
  color: var(--gold-light);
  opacity: 0.75;
}

.mouse-scroll {
  animation: mouse-bob 2s ease-in-out infinite;
}

.mouse-wheel {
  transform-origin: 13px 12px;
  animation: mouse-wheel-scroll 1.6s ease-in-out infinite;
}

@keyframes mouse-wheel-scroll {
  0% {
    opacity: 1;
    transform: translateY(0);
  }

  60% {
    opacity: 0;
    transform: translateY(10px);
  }

  61% {
    opacity: 0;
    transform: translateY(0);
  }

  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes mouse-bob {

  0%,
  100% {
    transform: translateY(0);
  }

  50% {
    transform: translateY(6px);
  }
}

/* ===================== FEATURES ===================== */
.features {
  padding: 100px 0;
  background: var(--white);
}

.section-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 30px;
  margin-bottom: 50px;
  flex-wrap: wrap;
}

.section-head h2 {
  font-size: clamp(2.3rem, 3vw, 3.1rem);
  margin-bottom: 14px;
}

.text-highlight {
  background: linear-gradient(90deg, #5cc8ce, #0d5458) !important;
  -webkit-background-clip: text !important;
  background-clip: text !important;
  -webkit-text-fill-color: transparent !important;
  color: transparent !important;
  filter: drop-shadow(0px 0px 8px rgba(116, 226, 232, 0.4)) !important;
  display: inline-block !important;
}

.text-highlight-color {
  background: linear-gradient(90deg, #5cc8ce, #c9a654) !important;
  -webkit-background-clip: text !important;
  background-clip: text !important;
  -webkit-text-fill-color: transparent !important;
  color: transparent !important;
  filter: drop-shadow(0px 0px 8px rgba(116, 226, 232, 0.4)) !important;
  display: inline-block !important;
}

.dashed-line {
  width: 100%;
  height: 18px;
  margin-top: 16px;
  margin-bottom: 14px;
  background-image: repeating-linear-gradient(128deg,
      var(--teal) 0px,
      var(--teal) 2px,
      transparent 2px,
      transparent 10px);
  background-repeat: repeat-x;
  opacity: 0.55;
}

.section-sub {
  color: var(--text-muted);
  max-width: 420px;
  font-size: 0.98rem;
}

.seal {
  flex-shrink: 0;
}

.feature-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 22px;
}

.feature-card {
  background: var(--teal-light);
  border: 1px solid var(--border-light);
  border-radius: var(--radius);
  padding: 28px 26px;
  transition: transform 0.25s ease, box-shadow 0.25s ease;
}

.feature-card:hover {
  transform: translateY(-4px);
  box-shadow: var(--shadow-soft);
}

.feature-icon {
  width: 42px;
  height: 42px;
  border-radius: 11px;
  background: linear-gradient(135deg, #5cc8ce, #c9a654);
  color: var(--white);
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 16px;
}

.feature-card h3 {
  font-size: 1.08rem;
  margin-bottom: 8px;
}

.feature-card p {
  color: var(--text-muted);
  font-size: 0.9rem;
}

/* ===================== STEPS ===================== */
.steps {
  padding: 100px 0;
  background: var(--white);
}

.steps-head {
  text-align: center;
  max-width: 560px;
  margin: 0 auto 60px;
}

.steps-head h2 {
  font-size: clamp(2.3rem, 3vw, 3.1rem);
  margin-bottom: 14px;
}

.steps-head p {
  color: var(--text-muted);
}

.steps-grid {
  display: grid;
  grid-template-columns: 0.85fr 1.15fr;
  gap: 60px;
  align-items: center;
}

.steps-visual {
  position: relative;
  min-height: 420px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.steps-image {
  width: min(420px, 100%);
  filter: drop-shadow(0 25px 40px rgba(12, 38, 34, 0.2));
}

.steps-list {
  list-style: none;
  position: relative;
  padding-left: 44px;
}

.steps-list::before {
  content: '';
  position: absolute;
  left: 4px;
  top: 10px;
  bottom: 10px;
  width: 1.5px;
  background: var(--border-light);
}

.steps-list li {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 20px;
  padding-bottom: 38px;
}

.steps-list li:last-child {
  padding-bottom: 0;
}

.steps-list li::before {
  content: '';
  position: absolute;
  left: -44px;
  top: 36px;
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--teal);
  box-shadow: 0 0 0 4px var(--teal-light);
}

.step-num {
  font-family: var(--font-mono);
  font-size: 2.4rem;
  font-weight: 600;
  color: var(--teal);
  line-height: 1;
  min-width: 64px;
  margin-top: 4%;
}

.step-content {
  border-left: 2px solid var(--gold);
  padding-left: 20px;
}

.steps-list h3 {
  font-size: 1.1rem;
  color: var(--dark-2);
  margin-bottom: 8px;
}

.steps-list p {
  color: var(--text-muted);
  font-size: 0.92rem;
  max-width: 440px;
}

/* ===================== PRICING ===================== */
.pricing {
  background: radial-gradient(120% 140% at 85% 100%, #163f38 0%, #0c2622 55%, #081a17 100%);
  padding: 100px 0;
}

.pricing-inner {
  display: grid;
  grid-template-columns: 1.1fr 0.9fr;
  gap: 50px;
  align-items: center;
}

.pricing-copy h2 {
  color: var(--white);
  font-size: clamp(2.4rem, 3.4vw, 3.2rem);
  margin-bottom: 18px;
}

.pricing-copy p {
  color: var(--text-muted-light);
  max-width: 440px;
}

.pricing-card {
  position: relative;
  background: linear-gradient(160deg, #143b34, #0a201c);
  border: 1px solid rgba(217, 164, 65, 0.25);
  border-radius: var(--radius-lg);
  padding: 40px 36px;
  box-shadow: var(--shadow-soft);
  max-width: 434px;
  width: 100%;
  margin-left: auto;
}

.pricing-tick {
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
  width: 64px;
  height: 2px;
  border-radius: 2px;
  background: var(--gold);
  z-index: 2;
}

.pricing-tick--top {
  top: -1px;
}

.pricing-tick--bottom {
  bottom: -1px;
}

.pricing-card-head {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
}

.pricing-logo {
  width: 34px;
  height: 34px;
}

.pricing-card .logo-text strong {
  color: var(--white);
}

.pricing-divider {
  border: none;
  height: 1px;
  background: rgba(255, 255, 255, 0.14);
  margin: 24px 0;
}

.pricing-value {
  display: flex;
  align-items: baseline;
  justify-content: center;
  gap: 6px;
  color: var(--white);
  margin-bottom: 28px;
  font-family: var(--font-head);
  font-size: 22px;
}

.pricing-value sup {
  font-size: 1em;
  font-weight: 700;
}

.pricing-value span {
  font-size: 96px;
  font-weight: 800;
  line-height: 1;
}

.pricing-value sub {
  font-size: 1em;
  color: rgba(255, 255, 255, 0.75);
  font-weight: 500;
  margin-left: 2px;
}

.pricing-cta {
  width: 70%;
  margin: 0 auto;
  justify-content: space-between;
  color: var(--white);
  text-decoration: none;
  animation: pricing-cta-pulse 2.4s ease-out infinite;
}

.btn-icon-circle {
  width: 38px;
  height: 38px;
  border-radius: 50%;
  flex-shrink: 0;
  background: linear-gradient(135deg, var(--gold-light), var(--gold));
  color: var(--dark);
  display: flex;
  align-items: center;
  justify-content: center;
}

@keyframes pricing-cta-pulse {
  0% {
    box-shadow: 0 0 0 0 rgba(217, 164, 65, 0.45);
  }

  70% {
    box-shadow: 0 0 0 16px rgba(217, 164, 65, 0);
  }

  100% {
    box-shadow: 0 0 0 0 rgba(217, 164, 65, 0);
  }
}

.pricing-fine {
  color: var(--text-muted-light);
  font-size: 0.78rem;
  text-align: center;
}

/* ===================== FAQ ===================== */
.faq {
  background: var(--bg-faq);
  padding: 100px 0;
}

.faq h2 {
  text-align: center;
  font-size: clamp(2.3rem, 3vw, 3.1rem);
  margin-bottom: 46px;
}

.faq-list {
  max-width: 700px;
  margin: 0 auto;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.faq-item {
  background: var(--white);
  border: 1px solid var(--border-light);
  border-radius: 12px;
  overflow: hidden;
}

.faq-question {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  background: none;
  border: none;
  text-align: left;
  font-family: var(--font-body);
  font-weight: 700;
  font-size: 0.98rem;
  color: var(--text-dark);
  padding: 18px 22px;
  cursor: pointer;
}

.faq-question svg {
  flex-shrink: 0;
  color: var(--teal);
  transition: transform 0.25s ease;
}

.faq-item.open .faq-question svg {
  transform: rotate(90deg);
}

.faq-answer {
  max-height: 0;
  overflow: hidden;
  transition: max-height 0.3s ease, padding 0.3s ease;
  padding: 0 22px;
}

.faq-answer p {
  color: var(--text-muted);
  font-size: 0.92rem;
  padding-bottom: 20px;
}

.faq-item.open .faq-answer {
  max-height: 320px;
}

/* ===================== FINAL CTA ===================== */
.final-cta {
  background: radial-gradient(120% 140% at 50% 0%, #163f38 0%, #0c2622 60%, #081a17 100%);
  padding: 100px 0 40px;
  text-align: center;
}

.final-cta .badge {
  display: inline-flex;
}

.final-cta h2 {
  color: var(--white);
  font-size: clamp(2.1rem, 3.6vw, 3.2rem);
  margin-bottom: 18px;
}

.final-cta p {
  color: var(--text-muted-light);
  max-width: 480px;
  margin: 0 auto 34px;
}

.site-footer p {
  margin: 0;
}

.site-footer {
  margin-top: 90px;
  padding-top: 26px;
  border-top: 1px solid rgba(255, 255, 255, 0.08);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 10px;
  color: var(--text-muted-light);
  font-size: 0.82rem;
}

.footer-brand {
  display: flex;
  align-items: center;
  gap: 10px;
  font-family: var(--font-head);
  font-weight: 700;
  color: var(--white);
  font-size: 0.95rem;
}

.footer-logo {
  width: 26px;
  height: 26px;
}

/* ===================== RESPONSIVE ===================== */
@media (max-width: 980px) {
  .main-nav {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    flex-direction: column;
    align-items: flex-start;
    gap: 0;
    background: var(--dark-2);
    padding: 10px 24px 20px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  }

  .main-nav.open {
    display: flex;
  }

  .main-nav a {
    width: 100%;
    padding: 12px 0;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
  }

  .nav-toggle {
    display: flex;
  }

  .nav-toggle.active span:nth-child(1) {
    transform: translateY(7px) rotate(45deg);
  }

  .nav-toggle.active span:nth-child(2) {
    opacity: 0;
  }

  .nav-toggle.active span:nth-child(3) {
    transform: translateY(-7px) rotate(-45deg);
  }

  .hero-inner {
    grid-template-columns: 1fr;
    text-align: center;
  }

  .hero-copy {
    order: 1;
  }

  .hero-actions {
    justify-content: center;
  }

  .hero-text {
    margin-left: auto;
    margin-right: auto;
  }

  .hero-visual {
    order: 2;
    margin-top: 20px;
    min-height: auto;
  }

  .demo-image {
    width: min(560px, 100%);
  }

  .glow-ring {
    width: 400px;
    height: 400px;
  }

  .section-head {
    flex-direction: column;
  }

  .feature-grid {
    grid-template-columns: repeat(2, 1fr);
  }

  .steps-grid {
    grid-template-columns: 1fr;
  }

  .step-num {
    font-size: 2rem;
    min-width: 48px;
  }

  .steps-visual {
    min-height: 320px;
    margin-bottom: 20px;
  }

  .pricing-inner {
    grid-template-columns: 1fr;
    text-align: center;
  }

  .pricing-copy p {
    margin-left: auto;
    margin-right: auto;
  }

  .pricing-card {
    margin: 0 auto;
  }
}

@media (max-width: 620px) {
  .header-inner {
    height: 70px;
  }

  .logo-text small {
    display: none;
  }

  .logo-mark {
    width: 34px;
    height: 34px;
  }

  .header-actions {
    gap: 10px;
  }

  .link-enter span {
    display: none;
  }

  .btn-sm {
    padding: 9px 14px;
    font-size: 0.8rem;
  }

  .btn-sm svg {
    display: none;
  }

  .nav-toggle {
    width: 28px;
    margin-left: -4px;
  }

  .feature-grid {
    grid-template-columns: 1fr;
  }

  .site-footer {
    flex-direction: column;
    align-items: center;
    text-align: center;
    justify-content: center;
  }
}

@media (max-width: 400px) {
  .header-inner {
    gap: 8px;
  }

  .logo-text strong {
    font-size: 1rem;
  }
}
</style>

<style>
html {
  scroll-behavior: smooth;
}
</style>
