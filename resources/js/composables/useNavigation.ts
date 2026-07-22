import type { Component } from 'vue';
import {
  PhHouse,
  PhCalendar,
  PhClipboardText,
  PhUsers,
  PhUserCircle,
  PhScissors,
  PhChartLine,
  PhUser,
  PhQuestion,
  PhGear,
  PhTag,
  PhReceipt,
  PhCreditCard,
  PhFolders,
  PhBuildings,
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
        label: 'Financeiro',
        defaultOpen: true,
        items: [
          { name: 'Relatórios', href: '/relatorios', icon: PhChartLine },
        ],
      },
      {
        label: 'Cadastros',
        defaultOpen: true,
        items: [
          { name: 'Profissionais', href: '/profissionais', icon: PhUserCircle },
          { name: 'Serviços', href: '/servicos', icon: PhScissors },
          {
            name: 'Categorias',
            href: '/categorias-servicos',
            icon: PhFolders,
            children: [
              { name: 'Categorias de Serviços', href: '/categorias-servicos', icon: PhTag },
              { name: 'Categorias de Despesas', href: '/categorias-despesas', icon: PhReceipt },
            ],
          },
        ],
      },
      {
        label: 'Conta',
        defaultOpen: false,
        items: [
          { name: 'Empresa', href: '/empresa', icon: PhBuildings },
          { name: 'Meus Dados', href: '/meus-dados', icon: PhUser },
          { name: 'Suporte', href: '/suporte', icon: PhQuestion },
          { name: 'Cobrança', href: '/billing', icon: PhCreditCard },
          { name: 'Configurações', href: '/settings', icon: PhGear },
        ],
      },
    ],
  };
}
