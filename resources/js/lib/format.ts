export function formatBRL(value: number): string {
  return new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
  }).format(value);
}

export function formatDateBR(
  value: string,
  options: { withYear?: boolean; withTime?: boolean } = {},
): string {
  const { withYear = true, withTime = false } = options;
  const isoString = value.includes('T') ? value : `${value}T00:00:00`;
  const fmtOptions: Intl.DateTimeFormatOptions = {
    day: '2-digit',
    month: '2-digit',
    ...(withYear && { year: 'numeric' }),
    ...(withTime && { hour: '2-digit', minute: '2-digit' }),
  };
  return new Intl.DateTimeFormat('pt-BR', fmtOptions).format(new Date(isoString));
}

export function formatTimeBR(value: string | null | undefined, fallback: string = '--'): string {
  return value ? value.slice(0, 5) : fallback;
}
