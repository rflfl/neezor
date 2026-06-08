import { onUnmounted, type Ref } from 'vue';

export function useClickOutside(
  el: Ref<HTMLElement | null>,
  handler: () => void
) {
  function onMouseDown(e: MouseEvent) {
    if (el.value && !el.value.contains(e.target as Node)) {
      handler();
    }
  }

  document.addEventListener('mousedown', onMouseDown);
  onUnmounted(() => document.removeEventListener('mousedown', onMouseDown));
}
