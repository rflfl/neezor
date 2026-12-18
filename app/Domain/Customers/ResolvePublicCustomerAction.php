<?php

namespace App\Domain\Customers;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Models\Customer;
use App\Services\TenantManager;
use LogicException;

final class ResolvePublicCustomerAction
{
    public function execute(array $values): Customer
    {
        if (! OrganizationWriteGuard::isActive(TenantManager::getTenantId())) {
            throw new LogicException('public_customer_requires_guard');
        }
        $key = ImportCustomerNormalizer::phoneKey($values['phone']);
        // Keep the public endpoint's existing permissive phone validation.
        $normalizable = in_array(strlen($key), [10, 11], true);
        foreach (Customer::orderByDesc('created_at')->orderByDesc('id')->cursor() as $customer) {
            if ($normalizable ? ImportCustomerNormalizer::phoneKey($customer->phone) === $key : $customer->phone === $values['phone']) {
                return $customer;
            }
        }

        return Customer::create(['name' => $values['name'], 'phone' => $values['phone'], 'email' => $values['email'] ?? null]);
    }
}
