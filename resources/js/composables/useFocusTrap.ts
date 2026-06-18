import { onBeforeUnmount, ref, watch, type Ref } from 'vue';

const FOCUSABLE_SELECTOR = [
  'a[href]',
  'area[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
  'audio[controls]',
  'video[controls]',
  '[contenteditable]:not([contenteditable="false"])',
].join(',');

function getFocusable(container: HTMLElement): HTMLElement[] {
  const nodes = Array.from(
    container.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR),
  );
  return nodes.filter(
    (node) =>
      !node.hasAttribute('disabled') &&
      node.getAttribute('aria-hidden') !== 'true' &&
      node.offsetParent !== null,
  );
}

export function useFocusTrap(
  active: Ref<boolean>,
  container: Ref<HTMLElement | null>,
  onEscape?: () => void,
) {
  const previouslyFocused = ref<HTMLElement | null>(null);

  function handleKeydown(event: KeyboardEvent) {
    if (!active.value || !container.value) return;

    if (event.key === 'Escape' && onEscape) {
      event.preventDefault();
      onEscape();
      return;
    }

    if (event.key !== 'Tab') return;

    const focusable = getFocusable(container.value);
    if (focusable.length === 0) {
      event.preventDefault();
      container.value.focus();
      return;
    }

    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const current = document.activeElement as HTMLElement | null;

    if (event.shiftKey) {
      if (current === first || !container.value.contains(current)) {
        event.preventDefault();
        last.focus();
      }
    } else {
      if (current === last || !container.value.contains(current)) {
        event.preventDefault();
        first.focus();
      }
    }
  }

  function focusFirst() {
    if (!container.value) return;
    const focusable = getFocusable(container.value);
    if (focusable.length > 0) {
      focusable[0].focus();
    } else {
      container.value.focus();
    }
  }

  watch(active, (open) => {
    if (open) {
      previouslyFocused.value = document.activeElement as HTMLElement | null;
      requestAnimationFrame(() => focusFirst());
      document.addEventListener('keydown', handleKeydown);
    } else {
      document.removeEventListener('keydown', handleKeydown);
      const prev = previouslyFocused.value;
      if (prev && typeof prev.focus === 'function') {
        prev.focus();
      }
      previouslyFocused.value = null;
    }
  });

  onBeforeUnmount(() => {
    document.removeEventListener('keydown', handleKeydown);
  });
}
