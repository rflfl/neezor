<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tenant Model
    |--------------------------------------------------------------------------
    |
    | O model que representa o tenant (organização) no sistema.
    |
    */
    'tenant_model' => \App\Models\Organization::class,

    /*
    |--------------------------------------------------------------------------
    | Tenant Finder
    |--------------------------------------------------------------------------
    |
    | A classe responsável por identificar o tenant atual baseado na requisição.
    |
    */
    'tenant_finder' => \App\Multitenancy\SubdomainTenantFinder::class,

    /*
    |--------------------------------------------------------------------------
    | Fallback Finder
    |--------------------------------------------------------------------------
    |
    | Se o primary finder não encontrar o tenant, este será usado.
    |
    */
    'fallback_finder' => \App\Multitenancy\UserCurrentOrganizationFinder::class,

    /*
    |--------------------------------------------------------------------------
    | Subdomains Reservados
    |--------------------------------------------------------------------------
    |
    | Subdomains que não devem ser tratados como tenants. Sincronizado
    | com OrganizationSlugService::RESERVED_SLUGS para que o cadastro
    | de uma organização e a resolução de tenant usem a mesma lista.
    |
    */
    'reserved_subdomains' => \App\Multitenancy\OrganizationSlugService::RESERVED_SLUGS,
];
