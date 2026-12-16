<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Crm\ConsentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Recording a consent the customer gave or withdrew outside the website
 * (by phone, in the shop, in a WhatsApp chat). Granting needs a note saying
 * how it was given - that note is kept as the proof.
 */
class CustomerConsentController extends Controller
{
    public function update(Request $request, Customer $customer, ConsentService $consents)
    {
        $data = $request->validate([
            'purpose' => ['required', Rule::in([ConsentPurpose::EventReminders->value, ConsentPurpose::Marketing->value])],
            'action' => ['required', Rule::in(['grant', 'revoke'])],
            'note' => ['nullable', 'string', 'max:500', 'required_if:action,grant'],
        ], [
            'note.required_if' => 'Razılığın necə alındığını yazın (məs. "telefonla razılıq verdi").',
            'note.max' => 'Qeyd çox uzundur.',
        ]);

        $purpose = ConsentPurpose::from($data['purpose']);
        $admin = $request->user('admin');
        $note = isset($data['note']) ? trim($data['note']) : null;

        $changed = DB::transaction(fn () => $data['action'] === 'grant'
            ? $consents->grant($customer, $purpose, Channel::WhatsApp, ConsentSource::Admin, $note, null, null, $admin)
            : $consents->revoke($customer, $purpose, Channel::WhatsApp, ConsentSource::Admin, $note, $admin));

        $message = match (true) {
            ! $changed => 'Razılıq artıq bu vəziyyətdədir.',
            $data['action'] === 'grant' => $purpose->label() . ': razılıq qeyd edildi.',
            default => $purpose->label() . ': razılıq geri götürüldü.',
        };

        return redirect()
            ->to(route('admin.customers.show', $customer) . '#consents')
            ->with('status', $message);
    }
}
