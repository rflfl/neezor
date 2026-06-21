import type { Component } from 'vue';
import {
  PhHouse,
  PhCalendar,
  PhClipboardText,
  PhUsers,
  PhUserCircle,
  PhScissors,
  PhPackage,
  PhWallet,
  PhArrowUp,
  PhArrowDown,
  PhMinus,
  PhPlus,
  PhChartLine,
  PhUser,
  PhQuestion,
  PhGear,
  PhTag,
  PhReceipt,
  PhCreditCard,
} from '@phosphor-icons/vue';

export interface NavItem {
  name: string;
  href: string;
  icon: Component;
  children?: NavItem[];
}

export interface NavGroup {
  label: string | null;
  defaultOpen: boolean;
  items: NavItem[];
}

export interface NavigationConfig {
  groups: NavGroup[];
}

export function useNavigation(): NavigationConfig {
  return {
    groups: [
      {
        label: null,
        defaultOpen: true,
        items: [
          { name: 'Dashboard', href: '/dashboard', icon: PhHouse },
        ],
      },
      {
        label: 'Operacional',
        defaultOpen: true,
        items: [
          { name: 'Agenda', href: '/agenda', icon: PhCalendar },
          { name: 'Lançamentos', href: '/lancamentos', icon: PhClipboardText },
          { name: 'Clientes', href: '/clientes', icon: PhUsers },
        ],
      },
      {
        label: 'Cadastros',
        defaultOpen: true,
        items: [
          { name: 'Profissionais', href: '/profissionais', icon: PhUserCircle },
          { name: 'Serviços', href: '/servicos', icon: PhScissors },
          { name: 'Pacotes', href: '/pacotes', icon: PhPackage },
          { name: 'Categorias de Serviços', href: '/categorias-servicos', icon: PhTag },
          { name: 'Categorias de Despesas', href: '/categorias-despesas', icon: PhReceipt },
        ],
      },
      {
        label: 'Financeiro',
        defaultOpen: true,
        items: [
          {
            name: 'Caixa',
            href: '/caixa',
            icon: PhWallet,
            children: [
              { name: 'Visão Geral', href: '/caixa', icon: PhWallet },
              { name: 'Entradas', href: '/caixa/transacoes/entrada', icon: PhArrowUp },
              { name: 'Saídas', href: '/caixa/transacoes/saida', icon: PhArrowDown },
              { name: 'Sangrias', href: '/caixa/transacoes/sangria', icon: PhMinus },
              { name: 'Suprimentos', href: '/caixa/transacoes/suprimento', icon: PhPlus },
            ],
          },
          { name: 'Relatórios', href: '/relatorios', icon: PhChartLine },
        ],
      },
      {
        label: 'Conta',
        defaultOpen: false,
        items: [
          { name: 'Meus Dados', href: '/meus-dados', icon: PhUser },
          { name: 'Suporte', href: '/suporte', icon: PhQuestion },
          { name: 'Cobrança', href: '/billing', icon: PhCreditCard },
          { name: 'Configurações', href: '/settings', icon: PhGear },
        ],
      },
    ],
  };
}
