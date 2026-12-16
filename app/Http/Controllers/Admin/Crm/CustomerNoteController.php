<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\AdminRole;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

/** Internal notes on a customer, visible to the shop's team only. */
class CustomerNoteController extends Controller
{
    public function store(Request $request, Customer $customer, AuditLogger $audit)
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'is_pinned' => ['nullable', 'boolean'],
        ], [
            'body.required' => 'Qeydin mətnini yazın.',
            'body.max' => 'Qeyd çox uzundur (ən çox 2000 simvol).',
        ]);

        $note = $customer->notes()->create([
            'admin_id' => $request->user('admin')->getKey(),
            'body' => trim($data['body']),
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
        ]);

        $audit->record('note.created', $note, $customer);

        return redirect()
            ->to(route('admin.customers.show', $customer) . '#notes')
            ->with('status', 'Qeyd əlavə edildi.');
    }

    public function destroy(Request $request, Customer $customer, CustomerNote $note, AuditLogger $audit)
    {
        $admin = $request->user('admin');

        // The author can remove their own note; owners and administrators any note.
        abort_unless(
            $note->admin_id === $admin->getKey() || in_array($admin->role, [AdminRole::Owner, AdminRole::Admin], true),
            403
        );

        $note->delete();

        $audit->record('note.deleted', null, $customer, metadata: ['note_id' => $note->getKey()]);

        return redirect()
            ->to(route('admin.customers.show', $customer) . '#notes')
            ->with('status', 'Qeyd silindi.');
    }
}
