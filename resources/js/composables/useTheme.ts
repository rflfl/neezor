import { ref } from 'vue';

export type Theme = 'light' | 'dark';

const STORAGE_KEY = 'theme';

const theme = ref<Theme>('light');

function readStoredTheme(): Theme | null {
  try {
    const stored = localStorage.getItem(STORAGE_KEY);
    return stored === 'light' || stored === 'dark' ? stored : null;
  } catch {
    return null;
  }
}

function writeStoredTheme(value: Theme): void {
  try {
    localStorage.setItem(STORAGE_KEY, value);
  } catch {
    // localStorage unavailable (private mode, storage disabled) — theme stays in-memory only.
  }
}

function prefersDark(): boolean {
  try {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
  } catch {
    return false;
  }
}

function applyTheme(value: Theme): void {
  document.documentElement.classList.toggle('dark', value === 'dark');
}

function initTheme(): void {
  const stored = readStoredTheme();
  theme.value = stored ?? (prefersDark() ? 'dark' : 'light');
  applyTheme(theme.value);
}

function toggleTheme(): void {
  theme.value = theme.value === 'dark' ? 'light' : 'dark';
  applyTheme(theme.value);
  writeStoredTheme(theme.value);
}

export function useTheme() {
  return { theme, toggleTheme, initTheme };
}
