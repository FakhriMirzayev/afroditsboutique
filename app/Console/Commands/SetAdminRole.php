<?php

namespace App\Console\Commands;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

class SetAdminRole extends Command
{
    protected $signature = 'admin:set-role
        {email : Adminin e-poçtu}
        {role : owner, admin, manager və ya receptionist}';

    protected $description = 'Adminin rolunu dəyişir.';

    public function handle(AuditLogger $audit): int
    {
        $role = AdminRole::tryFrom((string) $this->argument('role'));

        if (! $role) {
            $this->error('Rol yalnız bunlardan biri ola bilər: ' . implode(', ', AdminRole::values()) . '.');

            return self::FAILURE;
        }

        $admin = Admin::where('email', $this->argument('email'))->first();

        if (! $admin) {
            $this->error('Bu e-poçtla admin tapılmadı.');

            return self::FAILURE;
        }

        // Never leave the shop without an active owner.
        $otherOwners = Admin::active()
            ->where('role', AdminRole::Owner->value)
            ->whereKeyNot($admin->getKey())
            ->exists();

        if ($admin->isOwner() && $role !== AdminRole::Owner && ! $otherOwners) {
            $this->error('Bu yeganə aktiv sahibkardır. Əvvəl başqa bir sahibkar təyin edin.');

            return self::FAILURE;
        }

        $from = $admin->role?->value;
        $admin->update(['role' => $role]);

        $audit->record('admin.role_changed', $admin, changes: ['role' => ['from' => $from, 'to' => $role->value]]);

        $this->info("{$admin->email}: {$role->label()}");

        return self::SUCCESS;
    }
}
