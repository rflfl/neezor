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
    | Subdomains que não devem ser tratados como tenants.
    |
    */
    'reserved_subdomains' => [
        'www', 'app', 'api', 'admin', 'mail', 'ftp', 'smtp', 'pop', 'imap',
    ],
];
