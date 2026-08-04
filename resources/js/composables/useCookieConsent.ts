import { ref, computed } from 'vue';
import { loadClarity } from '@/lib/clarity';

const COOKIE_NAME = 'neezor_cookie_consent';
const COOKIE_MAX_AGE_SECONDS = 60 * 60 * 24 * 365 * 2; // 2 years, matches the retention stated in the privacy policy

type ConsentValue = 'granted' | 'denied';

function readCookie(name: string): string | null {
  const match = document.cookie.split('; ').find((row) => row.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.split('=')[1]) : null;
}

function writeCookie(name: string, value: string) {
  document.cookie = `${name}=${encodeURIComponent(value)}; max-age=${COOKIE_MAX_AGE_SECONDS}; path=/; SameSite=Lax`;
}

const stored = readCookie(COOKIE_NAME) as ConsentValue | null;
const status = ref<ConsentValue | 'pending'>(stored ?? 'pending');
const showBanner = ref(status.value === 'pending');

if (status.value === 'granted') {
  const projectId = import.meta.env.VITE_CLARITY_PROJECT_ID as string | undefined;
  if (projectId) loadClarity(projectId);
}

export function useCookieConsent() {
  function accept() {
    writeCookie(COOKIE_NAME, 'granted');
    status.value = 'granted';
    showBanner.value = false;

    const projectId = import.meta.env.VITE_CLARITY_PROJECT_ID as string | undefined;
    if (projectId) loadClarity(projectId);
  }

  function reject() {
    writeCookie(COOKIE_NAME, 'denied');
    status.value = 'denied';
    showBanner.value = false;
  }

  function openPreferences() {
    showBanner.value = true;
  }

  return {
    status: computed(() => status.value),
    showBanner,
    accept,
    reject,
    openPreferences,
  };
}
