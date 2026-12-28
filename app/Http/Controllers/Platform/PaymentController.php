<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\PlatformUser;
use App\Models\Platform\SubscriptionPayment;
use App\Subscriptions\Length;
use App\Subscriptions\PaymentDesk;
use App\Subscriptions\StoreStatus;
use App\Support\PanelFormat;
use Illuminate\Http\Request;

/** What stores paid: check, approve, reject. Recording one is on the store's own page. */
class PaymentController extends PanelController
{
    public const FILTERS = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'];

    public function index(Request $request)
    {
        $filter = is_string($request->query('status')) && isset(self::FILTERS[$request->query('status')]) ? $request->query('status') : 'pending';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $like = '%'.addcslashes($search, '%_\\').'%';

        return view('platform.payments.index', [
            'payments' => SubscriptionPayment::with('merchant')
                ->when($filter !== 'all', fn ($query) => $query->where('status', $filter))
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('transaction_id', 'like', $like)
                    ->orWhereHas('merchant', fn ($store) => $store->where('name', 'like', $like)->orWhere('slug', 'like', $like))))
                // The one that waits longest comes first; otherwise the newest.
                ->orderBy('id', $filter === 'pending' ? 'asc' : 'desc')->paginate(25)->withQueryString(),
            'filter' => $filter, 'filters' => self::FILTERS, 'search' => $search, 'methods' => config('platform.subscription.methods'),
        ]);
    }

    public function show(SubscriptionPayment $payment)
    {
        $status = StoreStatus::of($payment->merchant);

        return view('platform.payments.show', [
            'payment' => $payment->load('subscription'), 'status' => $status,
            'length' => $status->period?->plan?->length() ?? Length::parse(config('platform.subscription.default_length')),
            'price' => $status->period?->plan?->price ?? $status->period?->price,
            'decidedBy' => $payment->decided_by ? PlatformUser::find($payment->decided_by)?->name : null,
            'methods' => config('platform.subscription.methods'),
        ]);
    }

    public function approve(Request $request, SubscriptionPayment $payment, PaymentDesk $desk)
    {
        $input = $request->validate([
            'ends' => 'required|in:plan,length,date',
            'length_count' => 'nullable|required_if:ends,length|integer|min:1|max:1000', 'length_unit' => 'nullable|required_if:ends,length|in:day,month,year',
            'ends_on' => 'nullable|required_if:ends,date|date_format:Y-m-d',
            'note' => 'nullable|string|max:500',
        ], ['ends_on.required_if' => 'Choose the last day.', 'length_count.required_if' => 'Write how long.']);
        if ($payment->status === 'approved') {
            return redirect()->route('platform.payments.show', $payment)->with('warning', 'This payment was already approved. Nothing was changed.');
        }

        $length = match ($input['ends']) {
            'length' => new Length((int) $input['length_count'], $input['length_unit']),
            'date' => $input['ends_on'],
            default => null,
        };
        $payment = $this->guarded(fn () => $desk->approve($payment, $this->me(), $input['note'] ?? null, length: $length));

        return redirect()->route('platform.payments.show', $payment)
            ->with('success', 'Approved. '.$payment->merchant->name.' is paid until '.PanelFormat::day($payment->subscription->ends_on).'.');
    }

    public function reject(Request $request, SubscriptionPayment $payment, PaymentDesk $desk)
    {
        $note = $request->validate(['note' => 'required|string|max:500'], ['note.required' => 'Write why; the store owner sees it.'])['note'];
        $this->guarded(fn () => $desk->reject($payment, $note, $this->me()));

        return redirect()->route('platform.payments.show', $payment)->with('success', 'Rejected. The store owner sees your note and can send the payment again.');
    }
}
