<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\Relationship;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Crm\CustomerEventRequest;
use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\EventType;
use App\Services\Crm\CustomerEventService;
use App\Support\Crm\Calendar;
use Illuminate\Http\Request;

/** A customer's special days, as entered or confirmed by the team. */
class CustomerEventController extends Controller
{
    public function __construct(private readonly CustomerEventService $events)
    {
    }

    public function create(Customer $customer)
    {
        return view('admin.crm.events.form', $this->formData($customer, new CustomerEvent([
            'is_recurring' => true,
            'reminder_enabled' => $customer->hasConsent(ConsentPurpose::EventReminders, Channel::WhatsApp),
        ])));
    }

    public function store(CustomerEventRequest $request, Customer $customer)
    {
        $this->events->createByAdmin($customer, $request->validated(), $request->user('admin'));

        return redirect()
            ->to(route('admin.customers.show', $customer) . '#events')
            ->with('status', 'Xüsusi gün əlavə edildi.');
    }

    public function edit(Customer $customer, CustomerEvent $event)
    {
        return view('admin.crm.events.form', $this->formData($customer, $event));
    }

    public function update(CustomerEventRequest $request, Customer $customer, CustomerEvent $event)
    {
        $this->events->updateByAdmin($event, $request->validated());

        return redirect()
            ->to(route('admin.customers.show', $customer) . '#events')
            ->with('status', 'Xüsusi gün yeniləndi.');
    }

    public function archive(Request $request, Customer $customer, CustomerEvent $event)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->events->archive($event, $data['reason'] ?? null);

        return redirect()
            ->to(route('admin.customers.show', $customer) . '#events')
            ->with('status', 'Xüsusi gün arxivə göndərildi; onun üçün xatırlatma olmayacaq.');
    }

    public function restore(Customer $customer, CustomerEvent $event)
    {
        $this->events->restore($event);

        return redirect()
            ->to(route('admin.customers.show', $customer) . '#events')
            ->with('status', 'Xüsusi gün arxivdən qaytarıldı.');
    }

    public function verify(Request $request, Customer $customer, CustomerEvent $event)
    {
        $this->events->verify($event, $request->user('admin'));

        return redirect()
            ->to(route('admin.customers.show', $customer) . '#events')
            ->with('status', 'Tarix təsdiqləndi.');
    }

    /** @return array<string, mixed> */
    private function formData(Customer $customer, CustomerEvent $event): array
    {
        return [
            'customer' => $customer,
            'event' => $event,
            'eventTypes' => EventType::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $event->event_type_id))
                ->ordered()
                ->get(),
            'relationships' => Relationship::cases(),
            'months' => Calendar::months(),
        ];
    }
}
