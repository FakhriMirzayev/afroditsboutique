<?php

namespace App\Services;

use App\Enums\AuditActorType;
use App\Models\Admin;
use App\Models\Customer;

/** Who performed an audited action. */
final class AuditActor
{
    public function __construct(
        public readonly AuditActorType $type,
        public readonly ?int $id = null,
    ) {
    }

    public static function admin(Admin|int $admin): self
    {
        return new self(AuditActorType::Admin, $admin instanceof Admin ? $admin->getKey() : $admin);
    }

    public static function customer(Customer|int|null $customer): self
    {
        return new self(AuditActorType::Customer, $customer instanceof Customer ? $customer->getKey() : $customer);
    }

    public static function system(): self
    {
        return new self(AuditActorType::System);
    }

    public static function provider(): self
    {
        return new self(AuditActorType::Provider);
    }
}
