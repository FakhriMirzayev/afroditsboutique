<?php

namespace App\Console\Commands;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Creates an admin account without ever writing a password into the code,
 * the database seeders or the shell history: the password is typed in
 * hidden and only its hash is stored.
 *
 *   php artisan admin:create --role=owner
 *   php artisan admin:create --name="Ad Soyad" --email=admin@example.com --role=manager
 *
 * The very first account defaults to owner; after that the role must be chosen.
 */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create
        {--name= : Adminin adı}
        {--email= : Giriş üçün e-poçt}
        {--role= : owner, admin, manager və ya receptionist}';

    protected $description = 'Yeni admin hesabı yaradır (şifrə gizli daxil edilir, yalnız hash saxlanılır).';

    public function handle(AuditLogger $audit): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Ad')));
        $email = trim((string) ($this->option('email') ?: $this->ask('E-poçt')));
        $role = $this->option('role') ?: $this->defaultRole();

        $password = (string) $this->secret('Şifrə (ən azı 12 simvol, hərf və rəqəm)');
        $confirmation = (string) $this->secret('Şifrəni təkrar yazın');

        $validator = Validator::make(
            [
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255', 'unique:admins,email'],
                'role' => ['required', Rule::in(AdminRole::values())],
                'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
            ],
            [
                'name.required' => 'Ad boş ola bilməz.',
                'email.required' => 'E-poçt boş ola bilməz.',
                'email.email' => 'E-poçt düzgün formatda deyil.',
                'email.unique' => 'Bu e-poçtla admin artıq mövcuddur.',
                'role.required' => 'Rol seçilməlidir: --role=owner|admin|manager|receptionist',
                'role.in' => 'Rol yalnız bunlardan biri ola bilər: ' . implode(', ', AdminRole::values()) . '.',
                'password.required' => 'Şifrə boş ola bilməz.',
                'password.confirmed' => 'Şifrələr eyni deyil.',
                'password.min' => 'Şifrə ən azı 12 simvol olmalıdır.',
                'password.letters' => 'Şifrədə ən azı bir hərf olmalıdır.',
                'password.numbers' => 'Şifrədə ən azı bir rəqəm olmalıdır.',
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = Admin::create([
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'is_active' => true,
            'password' => Hash::make($password),
        ]);

        $audit->record('admin.created', $admin, metadata: ['email' => $admin->email, 'role' => $role]);

        $this->info("Admin yaradıldı: #{$admin->id} {$admin->email} ({$admin->role->label()})");

        return self::SUCCESS;
    }

    /** The first account is the owner; later ones must be chosen explicitly. */
    private function defaultRole(): ?string
    {
        if (! Admin::query()->exists()) {
            return AdminRole::Owner->value;
        }

        if (! $this->input->isInteractive()) {
            return null;
        }

        return $this->choice('Rol', AdminRole::values(), AdminRole::Receptionist->value);
    }
}
