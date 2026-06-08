<script setup lang="ts">
/**
 * MultiSelect.vue — Custom multi-select component with chips and popover.
 *
 * Keyboard shortcuts:
 *   Enter       — Open the popover
 *   Esc         — Close the popover
 *   ArrowUp/Dn  — Navigate options within the popover
 *   Space       — Toggle currently focused option
 *   Click chip X — Deselect that chip
 *   Click outside — Close the popover
 */
import { ref, computed, useId } from 'vue';
import { cn } from '@/lib/utils';
import { useClickOutside } from '@/composables/useClickOutside';

interface Option {
  id: number;
  name: string;
}

interface Props {
  modelValue: number[];
  options: Option[];
  placeholder?: string;
  error?: string;
  disabled?: boolean;
  ariaLabel?: string;
  ariaLabelledby?: string;
}

const props = withDefaults(defineProps<Props>(), {
  placeholder: 'Selecione...',
  error: '',
  disabled: false,
  ariaLabel: undefined,
  ariaLabelledby: undefined,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: number[]): void;
}>();

const popoverOpen = ref(false);
const wrapperRef = ref<HTMLElement | null>(null);
const triggerRef = ref<HTMLElement | null>(null);
const focusedIndex = ref(-1);
const listboxId = useId();

useClickOutside(wrapperRef, () => {
  popoverOpen.value = false;
});

const selectedOptions = computed(() =>
  props.options.filter(o => props.modelValue.includes(o.id))
);

const activeDescendantId = computed(() => {
  if (focusedIndex.value < 0) return undefined;
  const opt = props.options[focusedIndex.value];
  return opt ? `ms-option-${opt.id}` : undefined;
});

function toggleOption(id: number) {
  const current = [...props.modelValue];
  const idx = current.indexOf(id);
  if (idx >= 0) {
    current.splice(idx, 1);
  } else {
    current.push(id);
  }
  emit('update:modelValue', current);
}

function openPopover() {
  if (props.disabled) return;
  popoverOpen.value = true;
  focusedIndex.value = -1;
}

function togglePopover() {
  if (props.disabled) return;
  popoverOpen.value = !popoverOpen.value;
  focusedIndex.value = -1;
}

function handleKeyDown(e: KeyboardEvent) {
  if (props.disabled) return;

  if (e.key === 'Escape') {
    popoverOpen.value = false;
    return;
  }

  if (!popoverOpen.value) {
    if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
      e.preventDefault();
      openPopover();
    }
    return;
  }

  if (e.key === 'ArrowDown') {
    e.preventDefault();
    focusedIndex.value = Math.min(focusedIndex.value + 1, props.options.length - 1);
  } else if (e.key === 'ArrowUp') {
    e.preventDefault();
    focusedIndex.value = Math.max(focusedIndex.value - 1, 0);
  } else if (e.key === 'Enter' || e.key === ' ') {
    e.preventDefault();
    if (focusedIndex.value >= 0 && focusedIndex.value < props.options.length) {
      toggleOption(props.options[focusedIndex.value].id);
    }
  }
}

function onOptionMouseEnter(index: number) {
  focusedIndex.value = index;
}
</script>

<template>
  <div ref="wrapperRef" class="relative">
    <div
      ref="triggerRef"
      role="combobox"
      :tabindex="disabled ? -1 : 0"
      :aria-haspopup="'listbox'"
      :aria-controls="listboxId"
      :aria-expanded="popoverOpen"
      :aria-invalid="!!error"
      :aria-disabled="disabled"
      :aria-label="ariaLabel"
      :aria-labelledby="ariaLabelledby"
      :aria-activedescendant="activeDescendantId"
      :class="cn(
        'w-full flex flex-wrap items-center gap-1.5 px-4 py-2 text-left text-sm cursor-pointer',
        'bg-secondary/30 dark:bg-zinc-800 border rounded-xl',
        'focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none',
        disabled && 'opacity-50 cursor-not-allowed',
        error
          ? 'border-red-500 focus:border-red-500 focus:ring-red-500/20'
          : 'border-border/50'
      )"
      @click="togglePopover"
      @keydown="handleKeyDown"
    >
      <template v-if="selectedOptions.length > 0">
        <span
          v-for="opt in selectedOptions"
          :key="opt.id"
          class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-white bg-teal-600 rounded-full"
        >
          {{ opt.name }}
          <button
            type="button"
            :disabled="disabled"
            class="inline-flex items-center justify-center w-3.5 h-3.5 rounded-full hover:bg-teal-500 transition-colors"
            @click.stop="toggleOption(opt.id)"
            @keydown.stop
            :aria-label="`Remover ${opt.name}`"
          >
            <svg class="w-2.5 h-2.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M4 4l8 8M12 4l-8 8" />
            </svg>
          </button>
        </span>
      </template>
      <span v-else class="text-muted">{{ placeholder }}</span>
    </div>

    <p v-if="error" class="mt-1 text-sm text-red-500">{{ error }}</p>

    <div
      v-if="popoverOpen"
      :id="listboxId"
      class="absolute z-50 mt-1 w-full bg-white dark:bg-zinc-900 border border-border/50 rounded-xl shadow-lg"
      role="listbox"
      aria-multiselectable="true"
    >
      <div class="max-h-60 overflow-y-auto p-1">
        <div
          v-for="(opt, index) in options"
          :key="opt.id"
          :id="`ms-option-${opt.id}`"
          role="option"
          :aria-selected="modelValue.includes(opt.id)"
          :class="cn(
            'flex items-center gap-2 px-3 py-2 text-sm rounded-lg cursor-pointer transition-colors',
            modelValue.includes(opt.id)
              ? 'bg-teal-600/10 text-teal-700 dark:text-teal-300'
              : 'text-text dark:text-white hover:bg-secondary/50 dark:hover:bg-zinc-700',
            index === focusedIndex && 'ring-2 ring-teal-600/30'
          )"
          @click="toggleOption(opt.id)"
          @mouseenter="onOptionMouseEnter(index)"
        >
          <input
            type="checkbox"
            :checked="modelValue.includes(opt.id)"
            tabindex="-1"
            class="w-4 h-4 rounded border-border text-teal-600 focus:ring-teal-600/20 pointer-events-none"
          >
          {{ opt.name }}
        </div>
        <div
          v-if="options.length === 0"
          class="px-3 py-4 text-sm text-muted text-center"
        >
          Nenhuma opção disponível
        </div>
      </div>
    </div>
  </div>
</template>
