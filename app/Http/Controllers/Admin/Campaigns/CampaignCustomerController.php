<?php

namespace App\Http\Controllers\Admin\Campaigns;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentStatus;
use App\Enums\CustomerStatus;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Customer;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

/**
 * The "selected customers" audience of a campaign. Customers without a
 * marketing consent can be on the list, but they never get a message.
 */
class CampaignCustomerController extends Controller
{
    public function index(Request $request, Campaign $campaign)
    {
        abort_if($campaign->trashed(), 404);

        $search = mb_substr(trim((string) (is_string($request->query('q')) ? $request->query('q') : '')), 0, 100);
        $consents = fn ($query) => $query
            ->where('purpose', ConsentPurpose::Marketing->value)
            ->where('channel', Channel::WhatsApp->value)
            ->where('status', ConsentStatus::Granted->value);

        $selected = $campaign->selectedCustomers()
            ->with(['consents' => $consents])
            ->orderBy('full_name')
            ->paginate(50, ['customers.*'], 'page')
            ->withQueryString();

        $results = $search === '' ? collect() : Customer::query()
            ->where('status', '!=', CustomerStatus::Anonymized->value)
            ->search($search)
            ->whereNotIn('id', fn ($sub) => $sub->select('customer_id')->from('campaign_customers')->where('campaign_id', $campaign->getKey()))
            ->with(['consents' => $consents])
            ->orderBy('full_name')
            ->limit(30)
            ->get();

        return view('admin.campaigns.customers', [
            'campaign' => $campaign,
            'selected' => $selected,
            'results' => $results,
            'search' => $search,
            'canEdit' => $this->mayChange($campaign),
            'canSeeContact' => auth('admin')->user()->can('view_customer_contact'),
        ]);
    }

    public function store(Request $request, Campaign $campaign, AuditLogger $audit)
    {
        abort_if($campaign->trashed(), 404);

        if (! $this->mayChange($campaign)) {
            return redirect()->route('admin.campaigns.customers.index', $campaign)->with('error', 'Aktivləşdirilmiş kampaniyanın auditoriyasını yalnız administrator dəyişə bilər.');
        }

        $data = $request->validate([
            'customer_ids' => ['required', 'array', 'max:200'],
            'customer_ids.*' => ['integer'],
        ], [
            'customer_ids.required' => 'Ən azı bir müştəri seçin.',
        ]);

        $ids = Customer::query()
            ->whereKey(array_map('intval', $data['customer_ids']))
            ->where('status', '!=', CustomerStatus::Anonymized->value)
            ->pluck('id')
            ->all();

        $attach = [];

        foreach ($ids as $id) {
            $attach[$id] = ['added_by_admin_id' => $request->user('admin')->getKey(), 'created_at' => now()];
        }

        $before = $campaign->selectedCustomers()->count();
        $campaign->selectedCustomers()->syncWithoutDetaching($attach);
        $added = $campaign->selectedCustomers()->count() - $before;

        if ($added > 0) {
            $audit->record('campaign.audience_added', $campaign, metadata: ['count' => $added]);
        }

        return redirect()
            ->route('admin.campaigns.customers.index', [$campaign, 'q' => $request->input('q')])
            ->with('status', $added . ' müştəri auditoriyaya əlavə edildi.');
    }

    public function destroy(Campaign $campaign, Customer $customer, AuditLogger $audit)
    {
        abort_if($campaign->trashed(), 404);

        if (! $this->mayChange($campaign)) {
            return redirect()->route('admin.campaigns.customers.index', $campaign)->with('error', 'Aktivləşdirilmiş kampaniyanın auditoriyasını yalnız administrator dəyişə bilər.');
        }

        if ($campaign->selectedCustomers()->detach($customer->getKey()) > 0) {
            $audit->record('campaign.audience_removed', $campaign, $customer, metadata: ['customer_id' => $customer->getKey()]);
        }

        return redirect()->route('admin.campaigns.customers.index', $campaign)->with('status', 'Müştəri auditoriyadan çıxarıldı.');
    }

    private function mayChange(Campaign $campaign): bool
    {
        return $campaign->isDraft() || (bool) auth('admin')->user()?->can('send_campaigns');
    }
}
