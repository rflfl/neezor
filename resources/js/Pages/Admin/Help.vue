<script setup lang="ts">
import { PhBookOpen, PhBuildings, PhUsers, PhChartLine, PhCreditCard, PhClipboardText, PhUserSwitch, PhQuestion } from '@phosphor-icons/vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';

interface HelpSection {
  icon: any;
  title: string;
  paragraphs: string[];
}

const sections: HelpSection[] = [
  {
    icon: PhChartLine,
    title: 'Dashboard',
    paragraphs: [
      'O Dashboard exibe uma visão geral da saúde do negócio com KPIs como inquilinos ativos, em trial, novos cadastros, taxa de conversão trial→pago e taxa de churn. Os gráficos de MRR por plano e de aquisição por dia permitem acompanhar tendências de receita e crescimento.',
      'A tabela de Saúde Operacional lista todos os inquilinos com métricas individuais (clientes, serviços, transações, último login e última atividade). Você pode ordenar qualquer coluna clicando no cabeçalho.',
      'O painel "Menos Ativos" destaca os inquilinos com atividade mais antiga, ajudando a identificar contas abandonadas ou que precisam de atenção.',
    ],
  },
  {
    icon: PhBuildings,
    title: 'Tenants (Inquilinos)',
    paragraphs: [
      'A página de Tenants lista todas as organizações cadastradas na plataforma. Você pode visualizar detalhes de cada inquilino, incluindo plano, status, assinatura e usuários vinculados.',
      'Ações disponíveis: suspender, reativar, alterar plano, alterar status e estender trial. Todas as ações exigem um motivo (5–250 caracteres) e são registradas no log de auditoria.',
      'A suspensão cancela a assinatura ativa e impede o acesso do inquilino. A reativação restaura o acesso. A alteração de plano muda a assinatura e atualiza os valores de MRR.',
    ],
  },
  {
    icon: PhUsers,
    title: 'Users (Usuários)',
    paragraphs: [
      'A página de Usuários lista todos os usuários de todos os inquilinos. Você pode pesquisar, filtrar e visualizar detalhes de cada usuário, incluindo a qual organização pertencem e seu papel (admin ou atendente).',
      'Ação disponível: "Forçar redefinição de senha" — envia um e-mail de redefinição de senha para o usuário utilizando o broker de senhas do Laravel Fortify.',
      'Na página de detalhes do usuário, você também pode iniciar uma impersonação (ver seção Impersonation abaixo).',
    ],
  },
  {
    icon: PhCreditCard,
    title: 'Billing (Faturamento)',
    paragraphs: [
      'A seção de Faturamento gerencia planos, assinaturas e eventos de faturamento. Os planos definem os preços (em centavos) e estão disponíveis globalmente para todos os inquilinos.',
      'Você pode criar, editar e arquivar planos. Planos arquivados não podem ser atribuídos a novas assinaturas. O painel de Assinaturas lista todas as assinaturas ativas, em trial, canceladas e vencidas.',
      'A página de Faturas/Eventos registra todas as alterações manuais de faturamento, incluindo alterações de plano, extensões de trial e ajustes manuais.',
    ],
  },
  {
    icon: PhClipboardText,
    title: 'Audit Log (Log de Auditoria)',
    paragraphs: [
      'O Audit Log é um registro imutável e append-only de todas as ações realizadas no console administrativo. Cada entrada inclui o ator, a ação, o alvo (tipo e ID), metadados, IP e user-agent.',
      'Você pode filtrar por ação (exata ou com LIKE), ator, tipo/alvo, intervalo de datas e texto livre nos metadados. A paginação é de 50 itens por página.',
      'O CSV de exportação pode ser baixado com os mesmos filtros aplicados. A exportação NÃO gera uma entrada de auditoria adicional. A visualização da página, porém, registra um evento audit_log.view.',
    ],
  },
  {
    icon: PhUserSwitch,
    title: 'Impersonation (Impersonação)',
    paragraphs: [
      'A impersonação permite que você acesse a plataforma como se fosse um usuário específico, mantendo um registro completo da sessão. Para iniciar, clique em "Impersonate" na página de detalhes do usuário.',
      'Um link mágico é gerado (válido por 15 minutos) e exibido em uma modal. Ao clicar no link, você é autenticado como o usuário alvo. Um banner persistente amarelo indica que você está em uma sessão de impersonação.',
      'Para sair, clique em "Exit Impersonation" no banner. A sessão é encerrada, o log de auditoria registra a entrada e saída, e você é redirecionado de volta ao console administrativo.',
    ],
  },
  {
    icon: PhQuestion,
    title: 'Help (Ajuda)',
    paragraphs: [
      'Esta página de ajuda cobre todas as seções do console administrativo. Cada seção contém 3–4 frases explicando o propósito e as ações disponíveis.',
      'Se você tiver dúvidas ou precisar de suporte adicional, entre em contato com a equipe de desenvolvimento ou consulte a documentação técnica do projeto.',
      'Lembre-se: todas as ações realizadas aqui são registradas no log de auditoria e podem ser revisadas posteriormente.',
    ],
  },
];
</script>

<template>
  <AdminLayout title="Admin Console — Help">
    <div class="space-y-8">
      <div>
        <h2 class="text-2xl font-bold text-text dark:text-white">Help & Documentation</h2>
        <p class="text-muted">Quick reference for every section of the admin console</p>
      </div>

      <div class="grid grid-cols-1 gap-6">
        <div
          v-for="section in sections"
          :key="section.title"
          class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50"
        >
          <div class="flex items-start gap-4">
            <div class="w-10 h-10 rounded-lg bg-teal-100 dark:bg-teal-900/20 flex items-center justify-center shrink-0 mt-1">
              <component :is="section.icon" class="w-5 h-5 text-teal-600 dark:text-teal-400" />
            </div>
            <div class="space-y-3">
              <h3 class="text-lg font-semibold text-text dark:text-white">{{ section.title }}</h3>
              <p
                v-for="(paragraph, idx) in section.paragraphs"
                :key="idx"
                class="text-sm text-muted leading-relaxed"
              >
                {{ paragraph }}
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
