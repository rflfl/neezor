<?php

namespace App\Multitenancy;

use App\Models\Organization;
use Illuminate\Http\Request;

interface TenantFinder
{
    public function find(Request $request): ?Organization;
}
