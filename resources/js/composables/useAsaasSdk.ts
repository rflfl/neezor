/**
 * Loads the Asaas JS SDK (v3) on demand. The SDK tokenizes credit card
 * data on the client so the PAN/CVV never leave the browser.
 *
 * TODO: confirm the exact production URL with Asaas docs. The URL below
 * is the best-known estimate; update before going live if it differs.
 */
export interface AsaasCardToken {
  token: string;
}

export interface AsaasCardTokenizeArgs {
  number: string;
  holderName: string;
  expiryMonth: string;
  expiryYear: string;
  ccv: string;
}

declare global {
  interface Window {
    Asaas?: {
      card: {
        tokenize: (args: AsaasCardTokenizeArgs) => Promise<AsaasCardToken>;
      };
    };
  }
}

let loadingPromise: Promise<void> | null = null;

const SDK_URL = 'https://cdn.asaas.com/asaas.js';

/**
 * Lazy-load the Asaas SDK script (idempotent). Returns a promise that
 * resolves once window.Asaas is available.
 */
export function useAsaasSdk(): { ensureLoaded: () => Promise<void> } {
  function ensureLoaded(): Promise<void> {
    if (typeof window === 'undefined') return Promise.resolve();
    if (window.Asaas) return Promise.resolve();
    if (loadingPromise) return loadingPromise;

    loadingPromise = new Promise<void>((resolve, reject) => {
      const existing = document.querySelector<HTMLScriptElement>('script[data-asaas-sdk]');
      if (existing) {
        existing.addEventListener('load', () => resolve());
        existing.addEventListener('error', () => reject(new Error('Asaas SDK failed to load')));
        return;
      }
      const script = document.createElement('script');
      script.src = SDK_URL;
      script.async = true;
      script.defer = true;
      script.setAttribute('data-asaas-sdk', 'true');
      script.addEventListener('load', () => resolve());
      script.addEventListener('error', () => reject(new Error('Asaas SDK failed to load')));
      document.head.appendChild(script);
    });

    return loadingPromise;
  }

  return { ensureLoaded };
}
