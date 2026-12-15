<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from "vue";
import { Head, Link } from "@inertiajs/vue3";
import { initializeLandingAnimations } from "@/lib/landing/animations";

interface Plan {
    slug: string;
    name: string;
    description: string;
    price_cents: number;
    trial_days: number;
    max_professionals: number | null;
}

interface FaqItem {
    question: string;
    answer: string;
}

const props = defineProps<{
    canLogin: boolean;
    canRegister: boolean;
    trialDays: number;
    plans: Plan[];
    faqItems: FaqItem[];
}>();

const landingRoot = ref<HTMLElement | null>(null);
const featuredPlan = computed(() => props.plans[0] ?? null);
const featuredPrice = computed(() => {
    const [integer, cents] = ((featuredPlan.value?.price_cents ?? 0) / 100)
        .toFixed(2)
        .split(".");
    return { integer, cents };
});
const monthlyPrice = computed(() =>
    brl.format((featuredPlan.value?.price_cents ?? 0) / 100),
);
const professionalLimit = computed(() => {
    const limit = featuredPlan.value?.max_professionals;
    return limit
        ? `Até ${limit} ${limit === 1 ? "profissional" : "profissionais"}`
        : "Profissionais ilimitados";
});
const currentYear = new Date().getFullYear();
const brl = new Intl.NumberFormat("pt-BR", {
    style: "currency",
    currency: "BRL",
});
const professionals = ref(5);
const dailyVisits = ref(20);
// Estimates follow the reference: 26 days/month, R$95 ticket, 6% protected revenue.
const protectedRevenue = computed(() =>
    new Intl.NumberFormat("pt-BR", {
        style: "currency",
        currency: "BRL",
        maximumFractionDigits: 0,
    }).format(dailyVisits.value * 26 * 95 * 0.06),
);
const savedHours = computed(() =>
    Math.round(professionals.value * 2.2 + dailyVisits.value * 26 * 0.02),
);
const mobileNavOpen = ref(false);
const activeFaq = ref<number | null>(null);
const isScrolled = ref(false);
const scrollProgress = ref(0);
const activeSection = ref("inicio");
const activeChapter = ref({
    bg: "#061512",
    text: "#ffffff",
    muted: "rgba(255,255,255,0.76)",
    navTheme: "dark",
});
const pageStyle = computed(() => ({
    "--page-bg": activeChapter.value.bg,
    "--page-text": activeChapter.value.text,
    "--page-muted": activeChapter.value.muted,
}));
let disposeAnimations: (() => void) | undefined;
let events: AbortController | undefined;
let scrollFrame = 0;

function syncScroll() {
    isScrolled.value = window.scrollY > 24;
    const maxScroll = Math.max(
        1,
        document.documentElement.scrollHeight - window.innerHeight,
    );
    scrollProgress.value = Math.min(1, Math.max(0, window.scrollY / maxScroll));
    const chapters = Array.from(
        landingRoot.value?.querySelectorAll<HTMLElement>(".section-chapter") ??
            [],
    );
    const probeY = window.innerHeight * 0.45;
    const chapter =
        window.scrollY < 40
            ? chapters[0]
            : window.scrollY + window.innerHeight >=
                document.documentElement.scrollHeight - 40
              ? chapters.at(-1)
              : chapters.find((section) => {
                    const rect = section.getBoundingClientRect();
                    return rect.top <= probeY && rect.bottom >= probeY;
                });
    if (chapter) {
        activeSection.value = chapter.id;
        activeChapter.value = {
            bg: chapter.dataset.bg!,
            text: chapter.dataset.text!,
            muted: chapter.dataset.muted!,
            navTheme: chapter.dataset.navTheme!,
        };
    }
}

function scheduleScrollSync() {
    if (scrollFrame) return;
    scrollFrame = requestAnimationFrame(() => {
        scrollFrame = 0;
        syncScroll();
    });
}

function handleNavigation(event: MouseEvent) {
    if (!(event.target instanceof Element)) return;
    const link = event.target.closest<HTMLAnchorElement>('a[href^="#"]');
    if (!link) return;
    const target = landingRoot.value?.querySelector<HTMLElement>(
        link.getAttribute("href")!,
    );
    if (!target) return;
    event.preventDefault();
    mobileNavOpen.value = false;
    target.focus({ preventScroll: true });
    window.scrollTo({
        top: target.getBoundingClientRect().top + window.scrollY - 100,
        behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches
            ? "instant"
            : "smooth",
    });
}

onMounted(() => {
    const root = landingRoot.value!;
    events = new AbortController();
    const { signal } = events;
    window.addEventListener("scroll", scheduleScrollSync, {
        passive: true,
        signal,
    });
    window.addEventListener("resize", scheduleScrollSync, {
        passive: true,
        signal,
    });
    root.addEventListener("click", handleNavigation, { signal });
    document.addEventListener(
        "keydown",
        (event) => {
            if (event.key === "Escape" && mobileNavOpen.value) {
                mobileNavOpen.value = false;
                root.querySelector<HTMLButtonElement>("#navToggle")?.focus();
            }
        },
        { signal },
    );
    root.querySelectorAll<HTMLElement>(".color-card").forEach((card) => {
        card.addEventListener(
            "pointermove",
            (event) => {
                const rect = card.getBoundingClientRect();
                card.style.setProperty(
                    "--mx",
                    `${event.clientX - rect.left}px`,
                );
                card.style.setProperty("--my", `${event.clientY - rect.top}px`);
            },
            { signal },
        );
    });
    disposeAnimations = initializeLandingAnimations(root);
    syncScroll();
});

onUnmounted(() => {
    events?.abort();
    cancelAnimationFrame(scrollFrame);
    disposeAnimations?.();
});
</script>

<template>
    <Head
        title="Neezor — Sistema para Salão de Beleza: Agenda, Caixa e Comissões"
    />
    <div ref="landingRoot" class="lp-root" :style="pageStyle">
        <a href="#conteudo" class="skip-link">Ir para o conteúdo</a>

        <div class="grain-overlay" aria-hidden="true"></div>

        <div class="scroll-progress-track" aria-hidden="true">
            <div
                class="scroll-progress-bar"
                id="scrollProgressBar"
                :style="{ transform: `scaleX(${scrollProgress})` }"
            ></div>
        </div>

        <header
            class="site-header"
            id="siteHeader"
            :class="{ 'is-scrolled': isScrolled }"
            :data-theme="activeChapter.navTheme"
        >
            <div class="screen-wrap header-inner">
                <a href="#inicio" class="brand-logo" aria-label="Neezor Início">
                    <img
                        src="/images/landing/logo-header.webp"
                        alt="Neezor"
                        width="36"
                        height="36"
                        class="logo-mark"
                    />
                    <strong>Neezor</strong>
                </a>
                <nav class="nav-pill" aria-label="Navegação principal">
                    <a
                        href="#inicio"
                        class="nav-link"
                        :class="{ active: activeSection === 'inicio' }"
                        :aria-current="
                            activeSection === 'inicio' ? 'location' : undefined
                        "
                        >Início</a
                    >
                    <a
                        href="#recursos"
                        class="nav-link"
                        :class="{ active: activeSection === 'recursos' }"
                        :aria-current="
                            activeSection === 'recursos'
                                ? 'location'
                                : undefined
                        "
                        >Recursos</a
                    >
                    <a
                        href="#passos"
                        class="nav-link"
                        :class="{ active: activeSection === 'passos' }"
                        :aria-current="
                            activeSection === 'passos' ? 'location' : undefined
                        "
                        >Passos</a
                    >
                    <a
                        href="#impacto"
                        class="nav-link"
                        :class="{ active: activeSection === 'impacto' }"
                        :aria-current="
                            activeSection === 'impacto' ? 'location' : undefined
                        "
                        >Impacto</a
                    >
                    <a
                        href="#comecar"
                        class="nav-link"
                        :class="{ active: activeSection === 'comecar' }"
                        :aria-current="
                            activeSection === 'comecar' ? 'location' : undefined
                        "
                        >Preço</a
                    >
                    <a
                        href="#faq"
                        class="nav-link"
                        :class="{ active: activeSection === 'faq' }"
                        :aria-current="
                            activeSection === 'faq' ? 'location' : undefined
                        "
                        >FAQ</a
                    >
                </nav>
                <div class="header-actions">
                    <Link v-if="canLogin" href="/login" class="link-enter"
                        >Entrar</Link
                    >
                    <Link
                        v-if="canRegister"
                        href="/register"
                        class="btn-pill-cta btn-magnetic"
                    >
                        <span>Começar Grátis</span>
                        <span class="pill-arrow-circle" aria-hidden="true"
                            >↗</span
                        >
                    </Link>
                    <button
                        class="nav-toggle"
                        id="navToggle"
                        type="button"
                        :aria-label="
                            mobileNavOpen ? 'Fechar menu' : 'Abrir menu'
                        "
                        :aria-expanded="mobileNavOpen"
                        aria-controls="mobileDrawer"
                        @click="mobileNavOpen = !mobileNavOpen"
                    >
                        <span></span>
                        <span></span>
                        <span></span>
                    </button>
                </div>
            </div>

            <div
                class="mobile-drawer"
                id="mobileDrawer"
                :class="{ open: mobileNavOpen }"
                :aria-hidden="!mobileNavOpen"
                :inert="!mobileNavOpen"
            >
                <div class="mobile-drawer-inner">
                    <nav class="mobile-nav-list" aria-label="Menu mobile">
                        <a href="#inicio" class="mobile-nav-link">Início</a>
                        <a href="#recursos" class="mobile-nav-link">Recursos</a>
                        <a href="#passos" class="mobile-nav-link">Passos</a>
                        <a href="#impacto" class="mobile-nav-link">Impacto</a>
                        <a href="#comecar" class="mobile-nav-link">Preço</a>
                        <a href="#faq" class="mobile-nav-link">FAQ</a>
                    </nav>
                    <div class="mobile-drawer-actions">
                        <Link
                            v-if="canLogin"
                            href="/login"
                            class="btn-glass btn-full"
                            >Entrar</Link
                        >
                        <Link
                            v-if="canRegister"
                            href="/register"
                            class="btn-pill-cta btn-full"
                        >
                            <span>Testar {{ trialDays }} dias grátis</span>
                            <span class="pill-arrow-circle" aria-hidden="true"
                                >↗</span
                            >
                        </Link>
                    </div>
                </div>
            </div>
        </header>
        <main id="conteudo" tabindex="-1">
            <section
                id="inicio"
                tabindex="-1"
                class="section-chapter hero-section"
                data-bg="#061512"
                data-text="#ffffff"
                data-muted="rgba(255, 255, 255, 0.76)"
                data-nav-theme="dark"
            >
                <div class="screen-wrap">
                    <div class="hero-megacard">
                        <div
                            class="hero-orb hero-orb-gold"
                            aria-hidden="true"
                        ></div>
                        <div
                            class="hero-orb hero-orb-teal"
                            aria-hidden="true"
                        ></div>
                        <div class="hero-grid">
                            <div class="hero-copy">
                                <span class="eyebrow-pill hero-anim">
                                    <span
                                        class="pulse-dot"
                                        aria-hidden="true"
                                    ></span>
                                    <span
                                        >{{ trialDays }} dias grátis • Sem
                                        cartão</span
                                    >
                                </span>
                                <h1
                                    class="hero-title"
                                    aria-label="Seu salão. Mais elegante. Lucro real."
                                >
                                    <span class="line-wrap"
                                        ><span class="hero-line"
                                            >Seu salão.</span
                                        ></span
                                    >
                                    <span class="line-wrap"
                                        ><span class="hero-line"
                                            >Mais elegante.</span
                                        ></span
                                    >
                                    <span class="line-wrap"
                                        ><span class="hero-line text-gradient"
                                            >Lucro real.</span
                                        ></span
                                    >
                                </h1>
                                <p class="hero-lead hero-anim">
                                    Agenda online 24h, comissões automáticas e
                                    caixa diário em 3 segundos.
                                </p>
                                <div class="hero-cta-row hero-anim">
                                    <Link
                                        v-if="canRegister"
                                        href="/register"
                                        class="btn-pill-cta btn-lg btn-magnetic"
                                    >
                                        <span>Começar Agora</span>
                                        <span
                                            class="pill-arrow-circle"
                                            aria-hidden="true"
                                            >↗</span
                                        >
                                    </Link>
                                    <a
                                        href="#recursos"
                                        class="btn-glass btn-lg"
                                    >
                                        <span>Ver Recursos</span>
                                    </a>
                                </div>
                                <div class="hero-rating hero-anim">
                                    <span
                                        class="rating-stars"
                                        aria-hidden="true"
                                        >★★★★★</span
                                    >
                                    <strong>4.9/5</strong>
                                    <span class="rating-sep">•</span>
                                    <span>Salões e clínicas no Brasil</span>
                                </div>
                            </div>

                            <div class="hero-visual-stage" id="heroStage">
                                <div
                                    class="stage-aura"
                                    aria-hidden="true"
                                ></div>

                                <div class="hero-seal" aria-hidden="true">
                                    <svg viewBox="0 0 120 120" class="seal-svg">
                                        <circle
                                            cx="60"
                                            cy="60"
                                            r="54"
                                            fill="rgba(8,28,24,0.65)"
                                            stroke="#e8c574"
                                            stroke-width="1"
                                            stroke-dasharray="4 4"
                                        />
                                        <defs>
                                            <path
                                                id="heroSealPath"
                                                d="M 60, 60 m -40, 0 a 40,40 0 1,1 80,0 a 40,40 0 1,1 -80,0"
                                            />
                                        </defs>
                                        <text class="seal-svg-text">
                                            <textPath href="#heroSealPath">
                                                QUALIDADE • NEEZOR • GARANTIA •
                                            </textPath>
                                        </text>
                                        <circle
                                            cx="60"
                                            cy="60"
                                            r="19"
                                            fill="rgba(232,197,116,0.12)"
                                            stroke="#e8c574"
                                            stroke-width="1"
                                        />
                                        <path
                                            d="M51 60.5L57 66.5L69.5 53.5"
                                            stroke="#e8c574"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            fill="none"
                                        />
                                    </svg>
                                </div>
                                <div
                                    class="device-cluster"
                                    id="heroDeviceFrame"
                                >
                                    <img
                                        src="/images/landing/demo-sistema.webp"
                                        alt="Painel do sistema Neezor em laptop e celular"
                                        width="2048"
                                        height="1635"
                                        fetchpriority="high"
                                        class="hero-laptop-img"
                                    />
                                </div>
                            </div>
                        </div>

                        <div class="hero-stat-bar">
                            <div class="hsb-item">
                                <strong>3s</strong>
                                <span>Para lançar atendimento</span>
                            </div>
                            <div class="hsb-item">
                                <strong>100%</strong>
                                <span>Comissões automáticas</span>
                            </div>
                            <div class="hsb-item">
                                <strong>24/7</strong>
                                <span>Link de agendamento</span>
                            </div>
                            <div class="hsb-item">
                                <strong>&lt;&nbsp;30m</strong>
                                <span>Configuração completa</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section
                id="recursos"
                tabindex="-1"
                class="section-chapter features-section"
                data-bg="#f4f2ec"
                data-text="#081c18"
                data-muted="#486661"
                data-nav-theme="light"
            >
                <div class="screen-wrap">
                    <div class="section-split-head reveal-up">
                        <div>
                            <span class="eyebrow-pill eyebrow-light">
                                <span
                                    class="dot-teal"
                                    aria-hidden="true"
                                ></span>
                                <span>Sistema completo</span>
                            </span>
                            <h2 class="mega-h2">
                                Controle total.<br />
                                <span class="text-highlight"
                                    >Zero planilha.</span
                                >
                            </h2>
                        </div>
                        <div class="split-head-right">
                            <p class="short-sub">
                                Do link no Instagram ao fechamento do caixa em
                                segundos.
                            </p>
                            <Link
                                v-if="canRegister"
                                href="/register"
                                class="btn-pill-cta btn-magnetic"
                            >
                                <span>Testar {{ trialDays }} dias grátis</span>
                                <span
                                    class="pill-arrow-circle"
                                    aria-hidden="true"
                                    >↗</span
                                >
                            </Link>
                        </div>
                    </div>

                    <div class="color-bento-grid">
                        <article class="color-card card-white reveal-up">
                            <div class="cc-top">
                                <span class="cc-icon" aria-hidden="true">
                                    <svg
                                        width="24"
                                        height="24"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.4"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <rect
                                            x="3"
                                            y="4"
                                            width="18"
                                            height="18"
                                            rx="2"
                                        />
                                        <line x1="16" y1="2" x2="16" y2="6" />
                                        <line x1="8" y1="2" x2="8" y2="6" />
                                        <line x1="3" y1="10" x2="21" y2="10" />
                                    </svg>
                                </span>
                                <span class="cc-index">01</span>
                            </div>
                            <div class="cc-display-stat">24/7</div>
                            <div class="cc-body">
                                <h3>Agenda 24h</h3>
                                <p>
                                    Agendamento online sem conflito de horário.
                                </p>
                            </div>
                        </article>

                        <article class="color-card card-gold reveal-up">
                            <div class="cc-top">
                                <span
                                    class="cc-icon cc-icon-dark"
                                    aria-hidden="true"
                                >
                                    <svg
                                        width="24"
                                        height="24"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.4"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <line x1="12" y1="1" x2="12" y2="23" />
                                        <path
                                            d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"
                                        />
                                    </svg>
                                </span>
                                <span class="cc-index">02</span>
                            </div>
                            <div class="cc-display-stat">100%</div>
                            <div class="cc-body">
                                <h3>Comissão Exata</h3>
                                <p>Repasse calculado sozinho a cada serviço.</p>
                            </div>
                        </article>

                        <article class="color-card card-obsidian reveal-up">
                            <div class="cc-top">
                                <span
                                    class="cc-icon cc-icon-gold"
                                    aria-hidden="true"
                                >
                                    <svg
                                        width="24"
                                        height="24"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.4"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <polyline
                                            points="23 6 13.5 15.5 8.5 10.5 1 18"
                                        />
                                        <polyline points="17 6 23 6 23 12" />
                                    </svg>
                                </span>
                                <span class="cc-index">03</span>
                            </div>
                            <div class="cc-display-stat text-gradient">
                                +32%
                            </div>
                            <div class="cc-body">
                                <h3>Lucro Real</h3>
                                <p>Clareza total do que sobrou no caixa.</p>
                            </div>
                        </article>

                        <article class="color-card card-white reveal-up">
                            <div class="cc-top">
                                <span class="cc-icon" aria-hidden="true">
                                    <svg
                                        width="24"
                                        height="24"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.4"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <polygon
                                            points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"
                                        />
                                    </svg>
                                </span>
                                <span class="cc-index">04</span>
                            </div>
                            <div class="cc-display-stat">3 seg</div>
                            <div class="cc-body">
                                <h3>Caixa em 3s</h3>
                                <p>
                                    Registre atendimentos pelo celular em
                                    segundos.
                                </p>
                            </div>
                        </article>

                        <article
                            class="color-card card-mint card-wide reveal-up"
                        >
                            <div class="cc-wide-left">
                                <span class="cc-icon" aria-hidden="true">
                                    <svg
                                        width="24"
                                        height="24"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.4"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <path
                                            d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"
                                        />
                                        <circle cx="12" cy="7" r="4" />
                                    </svg>
                                </span>
                                <div class="cc-body">
                                    <h3>Clientes em Foco</h3>
                                    <p>
                                        Histórico, fórmulas e alertas de
                                        aniversário.
                                    </p>
                                </div>
                            </div>
                            <div class="cc-wide-stat">VIP</div>
                        </article>

                        <article
                            class="color-card card-emerald card-wide reveal-up"
                        >
                            <div class="cc-wide-left">
                                <span
                                    class="cc-icon cc-icon-gold"
                                    aria-hidden="true"
                                >
                                    <svg
                                        width="24"
                                        height="24"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.4"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <path
                                            d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"
                                        />
                                        <line x1="7" y1="7" x2="7.01" y2="7" />
                                    </svg>
                                </span>
                                <div class="cc-body">
                                    <h3>Catálogo 1-Click</h3>
                                    <p>
                                        Preços, durações e comissões em um
                                        toque.
                                    </p>
                                </div>
                            </div>
                            <div class="cc-wide-stat text-gold">1-Click</div>
                        </article>
                    </div>
                </div>
            </section>

            <section
                id="passos"
                tabindex="-1"
                class="section-chapter steps-section"
                data-bg="#071714"
                data-text="#ffffff"
                data-muted="rgba(255, 255, 255, 0.74)"
                data-nav-theme="dark"
            >
                <div class="screen-wrap">
                    <div class="steps-megacard" id="horizontalPinWrap">
                        <div class="steps-top-bar">
                            <div>
                                <span class="eyebrow-pill">
                                    <span
                                        class="pulse-dot"
                                        aria-hidden="true"
                                    ></span>
                                    <span>Como funciona</span>
                                </span>
                                <h2 class="mega-h2">
                                    Quatro etapas.<br />
                                    <span class="text-gradient"
                                        >Tudo pronto.</span
                                    >
                                </h2>
                            </div>
                            <div class="steps-controls">
                                <div class="steps-counter-display">
                                    <strong id="activeStepNum">01</strong>
                                    <span>/ 04</span>
                                </div>
                                <div class="steps-nav-arrows">
                                    <button
                                        type="button"
                                        class="step-arrow-btn"
                                        id="stepPrevBtn"
                                        aria-label="Etapa anterior"
                                    >
                                        ←
                                    </button>
                                    <button
                                        type="button"
                                        class="step-arrow-btn"
                                        id="stepNextBtn"
                                        aria-label="Próxima etapa"
                                    >
                                        →
                                    </button>
                                </div>
                                <div class="steps-bar-track" aria-hidden="true">
                                    <div
                                        class="steps-bar-fill"
                                        id="stepsProgressBar"
                                    ></div>
                                </div>
                            </div>
                        </div>
                        <div class="steps-stage">
                            <div class="steps-showcase">
                                <div
                                    class="showcase-glow"
                                    aria-hidden="true"
                                ></div>
                                <img
                                    src="/images/landing/mobile.webp"
                                    alt="Telas do aplicativo Neezor em dois celulares"
                                    width="1200"
                                    height="1255"
                                    loading="lazy"
                                    class="steps-phone-img"
                                />
                            </div>

                            <div
                                class="horizontal-viewport"
                                id="horizontalViewport"
                            >
                                <ol
                                    class="horizontal-track"
                                    id="horizontalTrack"
                                >
                                    <li
                                        class="step-arch-card step-ivory active"
                                        data-step="01"
                                        data-label="01 • Personalize"
                                    >
                                        <div class="sac-head">
                                            <span class="sac-num">01</span>
                                            <span class="sac-tag">~10 min</span>
                                        </div>
                                        <div class="sac-body">
                                            <h3>Personalize</h3>
                                            <p>
                                                Cadastre serviços, equipe, cores
                                                e o logo do seu salão.
                                            </p>
                                        </div>
                                        <div class="sac-foot">
                                            <span>Sua marca no controle</span>
                                            <Link
                                                v-if="canRegister"
                                                href="/register"
                                                class="corner-arrow corner-arrow-dark"
                                                aria-label="Começar etapa 1"
                                                >↗</Link
                                            >
                                        </div>
                                    </li>
                                    <li
                                        class="step-arch-card step-dark"
                                        data-step="02"
                                        data-label="02 • Link 24h"
                                    >
                                        <div class="sac-head">
                                            <span class="sac-num">02</span>
                                            <span class="sac-tag">~2 min</span>
                                        </div>
                                        <div class="sac-body">
                                            <h3>Link 24h</h3>
                                            <p>
                                                Cole no Instagram e WhatsApp.
                                                Clientes agendam sozinhos.
                                            </p>
                                        </div>
                                        <div class="sac-foot">
                                            <span
                                                >Agenda aberta dia e noite</span
                                            >
                                            <Link
                                                v-if="canRegister"
                                                href="/register"
                                                class="corner-arrow corner-arrow-gold"
                                                aria-label="Começar etapa 2"
                                                >↗</Link
                                            >
                                        </div>
                                    </li>
                                    <li
                                        class="step-arch-card step-gold"
                                        data-step="03"
                                        data-label="03 • Automatize"
                                    >
                                        <div class="sac-head">
                                            <span class="sac-num">03</span>
                                            <span class="sac-tag"
                                                >Automático</span
                                            >
                                        </div>
                                        <div class="sac-body">
                                            <h3>Automatize</h3>
                                            <p>
                                                Lembretes automáticos reduzem
                                                faltas e protegem seu caixa.
                                            </p>
                                        </div>
                                        <div class="sac-foot">
                                            <span>Menos horários vazios</span>
                                            <Link
                                                v-if="canRegister"
                                                href="/register"
                                                class="corner-arrow corner-arrow-dark"
                                                aria-label="Começar etapa 3"
                                                >↗</Link
                                            >
                                        </div>
                                    </li>
                                    <li
                                        class="step-arch-card step-teal"
                                        data-step="04"
                                        data-label="04 • Escale"
                                    >
                                        <div class="sac-head">
                                            <span class="sac-num">04</span>
                                            <span class="sac-tag"
                                                >Todo dia</span
                                            >
                                        </div>
                                        <div class="sac-body">
                                            <h3>Escale</h3>
                                            <p>
                                                Relatórios visuais mostram seu
                                                lucro real todos os dias.
                                            </p>
                                        </div>
                                        <div class="sac-foot">
                                            <span>Crescimento previsível</span>
                                            <Link
                                                v-if="canRegister"
                                                href="/register"
                                                class="corner-arrow corner-arrow-gold"
                                                aria-label="Começar etapa 4"
                                                >↗</Link
                                            >
                                        </div>
                                    </li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section
                id="impacto"
                tabindex="-1"
                class="section-chapter impact-section"
                data-bg="#f6f4ee"
                data-text="#081c18"
                data-muted="#2c4944"
                data-nav-theme="light"
            >
                <div class="screen-wrap">
                    <div class="giant-metrics-strip reveal-up">
                        <div class="gm-item">
                            <strong>30m<sup class="gm-accent">+</sup></strong>
                            <span>Configuração inicial</span>
                        </div>
                        <div class="gm-item">
                            <strong>0<sup class="gm-accent">%</sup></strong>
                            <span>Erros de repasse</span>
                        </div>
                        <div class="gm-item">
                            <strong>24h</strong>
                            <span>Agenda no Instagram</span>
                        </div>
                        <div class="gm-item">
                            <strong>100<sup class="gm-accent">%</sup></strong>
                            <span>Na nuvem e celular</span>
                        </div>
                    </div>

                    <div class="impact-megacard reveal-up">
                        <div class="impact-left">
                            <span class="eyebrow-pill">
                                <span
                                    class="pulse-dot"
                                    aria-hidden="true"
                                ></span>
                                <span>Simulador de impacto</span>
                            </span>
                            <h2 class="impact-h2">
                                Quanto volta pro seu bolso?
                            </h2>
                            <div class="impact-sliders">
                                <div class="impact-slider-group">
                                    <div class="slider-top">
                                        <label for="calcPros"
                                            >Profissionais</label
                                        >
                                        <strong id="calcProsVal"
                                            >{{ professionals }}
                                            {{
                                                professionals === 1
                                                    ? "profissional"
                                                    : "profissionais"
                                            }}</strong
                                        >
                                    </div>
                                    <input
                                        type="range"
                                        id="calcPros"
                                        min="1"
                                        max="30"
                                        v-model.number="professionals"
                                        class="range-input"
                                        :aria-valuetext="`${professionals} profissionais`"
                                    />
                                </div>
                                <div class="impact-slider-group">
                                    <div class="slider-top">
                                        <label for="calcDaily"
                                            >Atendimentos / dia</label
                                        >
                                        <strong id="calcDailyVal"
                                            >{{ dailyVisits }} / dia</strong
                                        >
                                    </div>
                                    <input
                                        type="range"
                                        id="calcDaily"
                                        min="5"
                                        max="80"
                                        v-model.number="dailyVisits"
                                        class="range-input"
                                        :aria-valuetext="`${dailyVisits} atendimentos por dia`"
                                    />
                                </div>
                            </div>
                        </div>
                        <div
                            class="impact-right"
                            aria-live="polite"
                            aria-atomic="true"
                        >
                            <div class="impact-tile impact-tile-gold">
                                <span class="it-kicker"
                                    >FATURAMENTO PROTEGIDO / MÊS</span
                                >
                                <strong class="it-big-num" id="resRevenue">{{
                                    protectedRevenue
                                }}</strong>
                                <p class="it-cap">
                                    Menos faltas e zero erro no caixa
                                </p>
                                <Link
                                    v-if="canRegister"
                                    href="/register"
                                    class="corner-arrow corner-arrow-dark it-arrow"
                                    aria-label="Proteger meu faturamento"
                                    >↗</Link
                                >
                            </div>

                            <div class="impact-tile impact-tile-emerald">
                                <span class="it-kicker"
                                    >TEMPO LIVRE SEM PLANILHA</span
                                >
                                <strong class="it-big-num" id="resHours"
                                    >+{{ savedHours }}h / mês</strong
                                >
                                <span
                                    v-if="featuredPlan"
                                    class="it-plan-pill"
                                    id="resPlan"
                                    >Plano {{ featuredPlan.name }} •
                                    {{ monthlyPrice }}/mês</span
                                >
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section
                id="comecar"
                tabindex="-1"
                class="section-chapter pricing-section"
                data-bg="#081c18"
                data-text="#ffffff"
                data-muted="rgba(255, 255, 255, 0.74)"
                data-nav-theme="dark"
            >
                <div class="screen-wrap">
                    <div class="single-price-megacard reveal-up">
                        <div class="spm-left">
                            <span class="eyebrow-pill">
                                <span
                                    class="pulse-dot"
                                    aria-hidden="true"
                                ></span>
                                <span>Valor único • Tudo incluso</span>
                            </span>
                            <h2 class="mega-h2">
                                Um plano completo.<br />
                                <span class="text-gradient"
                                    >Sem surpresas.</span
                                >
                            </h2>
                            <p class="spm-sub">
                                Acesso completo a todos os recursos por um valor
                                fixo acessível.
                            </p>
                            <ul class="spm-checks">
                                <li>Agenda Online 24h</li>
                                <li>Comissões Automáticas</li>
                                <li>Caixa em 3 Segundos</li>
                                <li>Relatórios de Lucro</li>
                                <li>Ficha de Clientes VIP</li>
                                <li>Clientes ilimitados</li>
                                <li>{{ professionalLimit }}</li>
                            </ul>
                        </div>
                        <div v-if="featuredPlan" class="spm-monolith">
                            <span class="spm-tag"
                                >{{ trialDays }} DIAS GRÁTIS • SEM CARTÃO</span
                            >
                            <div class="single-price-value">
                                <sup>R$</sup
                                ><strong>{{ featuredPrice.integer }}</strong
                                ><span
                                    >,{{ featuredPrice.cents }}
                                    <small>/mês</small></span
                                >
                            </div>
                            <Link
                                v-if="canRegister"
                                href="/register"
                                class="btn-pill-cta btn-lg spm-cta btn-magnetic"
                            >
                                <span>Começar Teste Grátis</span>
                                <span
                                    class="pill-arrow-circle"
                                    aria-hidden="true"
                                    >↗</span
                                >
                            </Link>
                            <p class="spm-fine">
                                {{ professionalLimit }} • Cancele quando quiser.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section
                id="faq"
                tabindex="-1"
                class="section-chapter faq-cta-section"
                data-bg="#eef4f2"
                data-text="#081c18"
                data-muted="#486661"
                data-nav-theme="light"
            >
                <div class="screen-wrap">
                    <div class="faq-split-layout">
                        <div class="faq-left reveal-up">
                            <span class="eyebrow-pill eyebrow-light">
                                <span
                                    class="dot-teal"
                                    aria-hidden="true"
                                ></span>
                                <span>Tire suas dúvidas</span>
                            </span>
                            <h2 class="mega-h2">
                                Dúvidas<br />
                                <span class="text-highlight">rápidas.</span>
                            </h2>
                        </div>
                        <div class="faq-list reveal-up" id="faqList">
                            <div
                                v-for="(item, index) in faqItems"
                                :key="item.question"
                                class="faq-item"
                                :class="{ open: activeFaq === index }"
                            >
                                <button
                                    :id="`faq-question-${index}`"
                                    type="button"
                                    class="faq-question"
                                    :aria-expanded="activeFaq === index"
                                    :aria-controls="`faq-answer-${index}`"
                                    @click="
                                        activeFaq =
                                            activeFaq === index ? null : index
                                    "
                                >
                                    <span>{{ item.question }}</span>
                                    <span class="faq-icon" aria-hidden="true"
                                        ><i></i><i></i
                                    ></span>
                                </button>
                                <div
                                    :id="`faq-answer-${index}`"
                                    class="faq-answer"
                                    role="region"
                                    :aria-labelledby="`faq-question-${index}`"
                                    :aria-hidden="activeFaq !== index"
                                    :inert="activeFaq !== index"
                                >
                                    <p>{{ item.answer }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="contato" class="cta-footer-stage">
                    <div class="screen-wrap cta-footer-wrap">
                        <div
                            class="bottom-giant-neezor"
                            id="bottomGiantNeezor"
                            aria-hidden="true"
                        >
                            <svg
                                viewBox="0 0 1400 245"
                                preserveAspectRatio="xMidYMax meet"
                                class="bottom-neezor-svg"
                            >
                                <text
                                    x="700"
                                    y="236"
                                    text-anchor="middle"
                                    textLength="1392"
                                    lengthAdjust="spacing"
                                >
                                    NEEZOR
                                </text>
                            </svg>
                        </div>
                        <div class="cta-megacard-wrap reveal-up">
                            <div class="cta-notch-orb" aria-hidden="true">
                                <img
                                    src="/images/landing/logo-header.webp"
                                    alt="Emblema Neezor"
                                    width="64"
                                    height="64"
                                />
                            </div>
                            <div class="cta-megacard">
                                <span class="eyebrow-pill">
                                    <span
                                        class="pulse-dot"
                                        aria-hidden="true"
                                    ></span>
                                    <span>Comece hoje mesmo</span>
                                </span>
                                <h2 class="mega-h2 cta-mega-h2">
                                    Chega de planilha.<br />
                                    <span class="text-gradient"
                                        >Comece grátis hoje.</span
                                    >
                                </h2>
                                <p class="cta-short-sub">
                                    {{ trialDays }} dias grátis. Sem cartão.
                                    Pronto em 30 minutos.
                                </p>
                                <Link
                                    v-if="canRegister"
                                    href="/register"
                                    class="btn-pill-cta btn-xl btn-magnetic"
                                >
                                    <span>Quero Testar o Neezor</span>
                                    <span
                                        class="pill-arrow-circle"
                                        aria-hidden="true"
                                        >↗</span
                                    >
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </main>
        <footer class="site-footer">
            <div class="screen-wrap footer-inner">
                <div class="footer-brand">
                    <img
                        src="/images/landing/logo-header.webp"
                        alt="Neezor"
                        width="28"
                        height="28"
                    />
                    <strong>Neezor</strong>
                    <span>• Gestão para Salão de Estética e Beleza</span>
                </div>
                <nav class="footer-links" aria-label="Links do rodapé">
                    <a href="#inicio">Início</a>
                    <a href="#recursos">Recursos</a>
                    <a href="#passos">Passos</a>
                    <a href="#comecar">Preço</a>
                    <a href="#faq">FAQ</a>
                    <Link v-if="canLogin" href="/login">Entrar</Link>
                    <a
                        href="/privacy-policy"
                        target="_blank"
                        rel="noopener noreferrer"
                        >Política de Privacidade</a
                    >
                </nav>
                <p class="footer-copy">
                    © {{ currentYear }} Neezor. Todos os direitos reservados.
                </p>
            </div>
            <div class="screen-wrap footer-bottom-bar">
                <p class="footer-credit">
                    Desenvolvido por
                    <a
                        href="https://martinelliartsweb.com.br"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="footer-credit-link"
                        >MartinelliArts Web</a
                    >
                </p>
            </div>
        </footer>
    </div>
</template>

<style scoped src="../../css/landing/website.css"></style>
