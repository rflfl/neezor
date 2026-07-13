declare module '@/composables/useMask' {
  export function useMask(): {
    unmask(value: string | number | null | undefined): string;
    maskPhone(value: string | number): string;
    maskCpf(value: string | number): string;
    maskCnpj(value: string | number): string;
    maskCpfCnpj(value: string | number): string;
    maskDate(value: string | number): string;
    maskCustom(value: string | number, pattern: string): string;
  };
}
