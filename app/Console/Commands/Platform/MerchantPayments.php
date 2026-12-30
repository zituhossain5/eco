<?php

namespace App\Console\Commands\Platform;

use App\Models\Platform\SubscriptionPayment;
use App\Subscriptions\PaymentDesk;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionProblem;
use Illuminate\Console\Command;

/**
 * Payments of stores until the system admin panel has a screen for them (Phase 4).
 *
 *   merchant:payments                                       payments waiting for a decision (--all: the last 50)
 *   merchant:payments --approve=12                          adds the next period, once
 *   merchant:payments --reject=12 --note="Not received"     the store owner sees the note
 *   merchant:payments --record=shop --method=cash --amount=12000      money received directly
 */
class MerchantPayments extends Command
{
    use ReadsSubscriptionOptions;

    protected $signature = 'merchant:payments
        {--all : Show decided payments too}
        {--approve= : Payment # to approve}
        {--reject= : Payment # to reject (needs --note)}
        {--record= : Store short name: save a payment you received and approve it}
        {--method= : bkash, nagad, bank or cash (with --record)}
        {--amount= : Amount in taka (with --record)}
        {--transaction= : Transaction ID (with --record)}
        {--note= : Note kept with the payment}
        {--start= : First day of the new period, instead of continuing}
        {--length= : Length of the new period, instead of the plan\'s}
        {--plan= : Plan of the new period; it counts from the first day of that period}';

    protected $description = 'Show, approve, reject or record subscription payments';

    public function handle(PaymentDesk $desk): int
    {
        return $this->guarded(function () use ($desk) {
            $this->onlyOne('approve', 'reject', 'record');
            $note = $this->option('note');
            $period = fn () => ['startsOn' => $this->dateOption('start'), 'length' => $this->lengthOption(), 'plan' => $this->planOption()];

            $payment = match (true) {
                $this->option('approve') !== null => $desk->approve($this->payment($this->option('approve')), null, $note, ...$period()),
                $this->option('reject') !== null => $desk->reject($this->payment($this->option('reject')), (string) $note),
                $this->option('record') !== null => $desk->record($this->store($this->option('record')), (string) $this->option('method'),
                    (string) $this->option('amount'), $this->option('transaction'), null, $note, ...$period()),
                default => null,
            };
            if ($payment === null) {
                return $this->list();
            }

            $this->info("Payment #{$payment->id}: {$payment->status}.");
            $this->line($this->describe(StoreStatus::of($payment->merchant)));
        });
    }

    private function payment(string $id): SubscriptionPayment
    {
        return SubscriptionPayment::find($id) ?? throw new SubscriptionProblem("There is no payment #{$id}.");
    }

    private function list(): int
    {
        $payments = SubscriptionPayment::with('merchant')->latest('id')
            ->when($this->option('all'), fn ($query) => $query->limit(50), fn ($query) => $query->where('status', 'pending'))->get();
        if ($payments->isEmpty()) {
            $this->line('No payments are waiting.');

            return self::SUCCESS;
        }
        $this->table(['#', 'Store', 'Date', 'Method', 'Amount', 'Transaction ID', 'Sent by', 'Status', 'Note'], $payments->map(fn ($payment) => [
            $payment->id, $payment->merchant->slug, $payment->created_at->setTimezone(config('platform.timezone'))->format('Y-m-d H:i'), $payment->method,
            $payment->amount, $payment->transaction_id ?? '-', $payment->submitted_by ?? 'system admin', $payment->status, $payment->decision_note,
        ]));

        return self::SUCCESS;
    }
}
