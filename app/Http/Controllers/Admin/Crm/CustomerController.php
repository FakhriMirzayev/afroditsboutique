<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Enums\AuditActorType;
use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentStatus;
use App\Enums\CustomerStatus;
use App\Enums\RecordSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Crm\CustomerRequest;
use App\Models\Admin;
use App\Models\ConsentEvent;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\CustomerEvent;
use App\Services\AuditLogger;
use App\Support\BusinessClock;
use Illuminate\Http\Request;

/** CRM: customer list and the Customer 360 page. */
class CustomerController extends Controller
{
    public const SORTS = [
        'recent' => 'Son sifariş',
        'spent' => 'Xərclənən məbləğ',
        'orders' => 'Sifariş sayı',
        'name' => 'Ad',
    ];

    public function index(Request $request)
    {
        $search = mb_substr($this->text($request, 'q'), 0, 100);
        $status = in_array($this->text($request, 'status'), ['active', 'blocked'], true) ? $this->text($request, 'status') : '';
        $consent = in_array($this->text($request, 'consent'), ['marketing', 'event_reminders'], true) ? $this->text($request, 'consent') : '';
        $sort = array_key_exists($this->text($request, 'sort'), self::SORTS) ? $this->text($request, 'sort') : 'recent';

        $customers = Customer::query()
            ->where('status', '!=', CustomerStatus::Anonymized->value)
            ->search($search)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($consent !== '', fn ($query) => $query->whereHas('consents', fn ($q) => $q
                ->where('purpose', $consent)
                ->where('channel', Channel::WhatsApp->value)
                ->where('status', ConsentStatus::Granted->value)))
            ->with(['consents' => fn ($query) => $query->where('status', ConsentStatus::Granted->value)])
            ->withCount(['events as upcoming_events_count' => fn ($query) => $query->upcomingWithin(30)])
            ->when($sort === 'recent', fn ($query) => $query->orderByRaw('last_order_at IS NULL')->orderByDesc('last_order_at')->orderByDesc('id'))
            ->when($sort === 'spent', fn ($query) => $query->orderByDesc('total_spent')->orderByDesc('id'))
            ->when($sort === 'orders', fn ($query) => $query->orderByDesc('orders_count')->orderByDesc('id'))
            ->when($sort === 'name', fn ($query) => $query->orderBy('full_name')->orderBy('id'))
            ->paginate(25)
            ->withQueryString();

        $granted = fn (ConsentPurpose $purpose) => CustomerConsent::query()
            ->where('purpose', $purpose->value)
            ->where('channel', Channel::WhatsApp->value)
            ->where('status', ConsentStatus::Granted->value)
            ->count();

        $stats = [
            'customers' => Customer::query()->where('status', '!=', CustomerStatus::Anonymized->value)->count(),
            'new_this_month' => Customer::query()
                ->where('created_at', '>=', BusinessClock::today()->startOfMonth()->utc())
                ->count(),
            'marketing' => $granted(ConsentPurpose::Marketing),
            'upcoming' => CustomerEvent::query()->upcomingWithin(30)->count(),
        ];

        return view('admin.crm.customers.index', [
            'customers' => $customers,
            'stats' => $stats,
            'filters' => compact('search', 'status', 'consent', 'sort'),
            'sorts' => self::SORTS,
        ]);
    }

    public function create()
    {
        return view('admin.crm.customers.form', ['customer' => new Customer()]);
    }

    public function store(CustomerRequest $request, AuditLogger $audit)
    {
        $customer = Customer::create($request->customerAttributes() + [
            'source' => RecordSource::Admin->value,
            'created_by_admin_id' => $request->user('admin')->getKey(),
        ]);

        $audit->record('customer.created', $customer, $customer, metadata: ['source' => RecordSource::Admin->value]);

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('status', 'Müştəri əlavə edildi.');
    }

    public function show(Customer $customer)
    {
        abort_if($customer->status === CustomerStatus::Anonymized, 404);

        $customer->load(['consents', 'createdBy']);

        $events = $customer->events()
            ->with('eventType')
            ->orderByRaw('archived_at IS NOT NULL')
            ->orderByRaw('next_occurrence_on IS NULL')
            ->orderBy('next_occurrence_on')
            ->get();

        $orders = $customer->orders()->withCount('items')->latest()->limit(20)->get();

        $notes = $customer->notes()->with('admin')->orderByDesc('is_pinned')->latest()->get();

        $activity = $customer->auditLogs()->latest('id')->limit(30)->get();
        $adminNames = Admin::query()
            ->whereIn('id', $activity->where('actor_type', AuditActorType::Admin)->pluck('actor_id')->filter()->unique())
            ->pluck('name', 'id');

        // WhatsApp consents: current state and the proof of the last change.
        $consents = [];
        foreach ([ConsentPurpose::EventReminders, ConsentPurpose::Marketing] as $purpose) {
            $consents[$purpose->value] = [
                'purpose' => $purpose,
                'current' => $customer->consents->first(fn (CustomerConsent $consent) => $consent->purpose === $purpose && $consent->channel === Channel::WhatsApp),
                'proof' => ConsentEvent::query()
                    ->where('customer_id', $customer->getKey())
                    ->where('purpose', $purpose->value)
                    ->where('channel', Channel::WhatsApp->value)
                    ->latest('id')
                    ->first(),
            ];
        }

        // WhatsApp messages: reminders and campaign messages (test messages have no customer).
        $messages = $customer->messages()->with(['campaignRun.campaign', 'template'])->latest('id')->limit(20)->get();

        return view('admin.crm.customers.show', compact('customer', 'events', 'orders', 'notes', 'activity', 'adminNames', 'consents', 'messages'));
    }

    public function edit(Customer $customer)
    {
        abort_if($customer->status === CustomerStatus::Anonymized, 404);

        return view('admin.crm.customers.form', compact('customer'));
    }

    public function update(CustomerRequest $request, Customer $customer, AuditLogger $audit)
    {
        abort_if($customer->status === CustomerStatus::Anonymized, 404);

        $customer->fill($request->customerAttributes());

        if (! $customer->isDirty()) {
            return redirect()->route('admin.customers.show', $customer)->with('status', 'Dəyişiklik edilmədi.');
        }

        $customer->save();

        $audit->record('customer.updated', $customer, $customer, AuditLogger::changesOf($customer));

        return redirect()
            ->route('admin.customers.show', $customer)
            ->with('status', 'Müştəri məlumatları yeniləndi.');
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }
}
