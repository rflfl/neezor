import { type ClassValue, clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}

export function firstError(errors: Record<string, string | string[]> | undefined, key: string): string | undefined {
  if (!errors?.[key]) return undefined;
  const e = errors[key];
  return Array.isArray(e) ? e[0] : e;
}