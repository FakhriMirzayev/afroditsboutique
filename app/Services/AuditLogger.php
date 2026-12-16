<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes the audit trail. Called explicitly from services (not hidden in
 * model observers) so every entry has a clear reason to exist.
 *
 * The actor defaults to the signed-in admin, otherwise "system" (scheduler,
 * console). Callers pass the actor explicitly for checkout (customer) and
 * webhooks (provider). Passwords and tokens are never passed in.
 */
class AuditLogger
{
    /**
     * @param array<string, array{from: mixed, to: mixed}>|null $changes
     * @param array<string, mixed> $metadata
     */
    public function record(
        string $action,
        ?Model $subject = null,
        Customer|int|null $customer = null,
        ?array $changes = null,
        array $metadata = [],
        ?AuditActor $actor = null,
    ): AuditLog {
        $actor ??= $this->currentActor();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return AuditLog::create([
            'actor_type' => $actor->type->value,
            'actor_id' => $actor->id,
            'action' => $action,
            'subject_type' => $subject ? Str::snake(class_basename($subject)) : null,
            'subject_id' => $subject?->getKey(),
            'customer_id' => $customer instanceof Customer ? $customer->getKey() : $customer,
            'changes' => $changes ?: null,
            'metadata' => $metadata ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit($request->userAgent(), 250, '') : null,
        ]);
    }

    public function currentActor(): AuditActor
    {
        $admin = Auth::guard('admin')->user();

        return $admin instanceof Admin ? AuditActor::admin($admin) : AuditActor::system();
    }

    /**
     * Old -> new values of the attributes changed by the model's last save.
     *
     * @param list<string>|null $only
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public static function changesOf(Model $model, ?array $only = null): array
    {
        $previous = $model->getPrevious();
        $changes = [];

        foreach ($model->getChanges() as $key => $value) {
            if ($key === $model->getUpdatedAtColumn() || ($only !== null && ! in_array($key, $only, true))) {
                continue;
            }

            $changes[$key] = ['from' => $previous[$key] ?? null, 'to' => $value];
        }

        return $changes;
    }
}
