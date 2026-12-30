@extends('backEnd.layouts.master')
@section('title', 'Account & Fund')

@section('content')
<style>
    .fund-dashboard { color: var(--bilai-text, #3a210f); }
    .fund-toolbar, .fund-panel, .fund-kpi { background: var(--bilai-surface, var(--spice-surface)); border: 1px solid var(--bilai-border, var(--spice-border)); border-radius: 8px; }
    .fund-toolbar, .fund-panel { padding: 18px; }
    .fund-filter-grid { display: grid; grid-template-columns: 1.25fr repeat(4, minmax(120px, .7fr)) auto; gap: 10px; align-items: end; }
    .fund-kpi-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
    .fund-kpi { min-height: 116px; padding: 16px; border-top: 4px solid var(--bilai-orange, var(--spice-primary)); }
    .fund-kpi--dark { border-top-color: var(--bilai-dark, #351600); }
    .fund-kpi--positive { border-top-color: #198754; }
    .fund-kpi--negative { border-top-color: #dc3545; }
    .fund-kpi__label { color: #806f61; font-size: 12px; font-weight: 600; }
    .fund-kpi__value { margin-top: 8px; color: var(--bilai-dark, #351600); font-size: 24px; font-weight: 700; line-height: 1.2; }
    .fund-kpi__hint { margin-top: 5px; color: #8b7b6e; font-size: 11px; }
    .fund-section-title { margin: 0 0 14px; color: var(--bilai-dark, #351600); font-size: 16px; font-weight: 700; }
    .fund-metric-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 20px; margin: 0; }
    .fund-metric-list > div { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-bottom: 1px solid var(--bilai-border, var(--spice-border)); }
    .fund-metric-list dt, .fund-metric-list dd { margin: 0; }
    .fund-metric-list dd { color: var(--bilai-dark, #351600); font-weight: 700; text-align: right; }
    .fund-table th { white-space: nowrap; }
    .fund-table td { vertical-align: middle; }
    .fund-source { text-transform: capitalize; }
    .fund-money-total { color: var(--bilai-dark, #351600); font-size: 24px; font-weight: 700; }
    .fund-money-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .fund-money-grid .form-label { margin-bottom: 4px; }
    @media (max-width: 1199px) { .fund-filter-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } .fund-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 575px) { .fund-toolbar, .fund-panel { padding: 14px; } .fund-filter-grid, .fund-kpi-grid, .fund-metric-list, .fund-money-grid { grid-template-columns: 1fr; } .fund-kpi { min-height: 0; } .fund-kpi__value { font-size: 21px; } }
</style>

<div class="container-fluid fund-dashboard">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div><h3 class="mb-1">Account & Fund</h3><div class="text-muted">Investment, sales, cost, expenses and profit from one accounting view.</div></div>
        <a href="{{ route('admin.fund.logs') }}" class="btn btn-outline-secondary btn-sm">Audit Logs</a>
    </div>

    <form method="GET" action="{{ route('admin.fund.index') }}" class="fund-toolbar mb-3">
        <h5 class="fund-section-title">Period & Export Report</h5>
        <div class="fund-filter-grid">
            <div><label class="form-label">Period</label><select name="mode" id="fund-period-mode" class="form-select">
                <option value="current_month" @selected($period['mode'] === 'current_month')>Current month</option>
                <option value="previous_month" @selected($period['mode'] === 'previous_month')>Previous month</option>
                <option value="month" @selected($period['mode'] === 'month')>Select month</option>
                <option value="year" @selected($period['mode'] === 'year')>Select year</option>
                <option value="custom" @selected($period['mode'] === 'custom')>Custom range</option>
                <option value="all" @selected($period['mode'] === 'all')>Full history</option>
            </select></div>
            <div data-period-field="year"><label class="form-label">Year</label><input type="number" name="year" min="2000" max="2100" class="form-control" value="{{ request('year', now()->year) }}"></div>
            <div data-period-field="month"><label class="form-label">Month</label><select name="month" class="form-select">@foreach(range(1, 12) as $month)<option value="{{ $month }}" @selected((int) request('month', now()->month) === $month)>{{ \Carbon\Carbon::create(null, $month)->format('F') }}</option>@endforeach</select></div>
            <div data-period-field="from"><label class="form-label">From</label><input type="date" name="from_date" class="form-control" value="{{ request('from_date') }}"></div>
            <div data-period-field="to"><label class="form-label">To</label><input type="date" name="to_date" class="form-control" value="{{ request('to_date') }}"></div>
            <div class="d-flex gap-2 flex-wrap">
                <button class="btn btn-primary" type="submit">Apply</button>
                <button class="btn btn-outline-secondary" type="submit" formaction="{{ route('admin.fund.export') }}">Download CSV</button>
                <button class="btn btn-outline-secondary" type="submit" formaction="{{ route('admin.fund.export.pdf') }}">Download PDF</button>
            </div>
        </div>
    </form>

    <div class="d-flex justify-content-between align-items-center mb-2"><h4 class="mb-0">Financial Summary</h4><small class="text-muted">{{ $period['label'] }}</small></div>
    <div class="fund-kpi-grid mb-4">
        @php
            $cards = [
                ['Recorded fund balance', $balance, 'Accounting entries only; see verified money on hand below', 'fund-kpi--dark'],
                ['Total investment', $summary['total_investment'], 'Initial plus all additional investment', ''],
                ['Investment in period', $summary['period_investment'], 'Owner capital added in this filter', ''],
                ['Sales revenue', $summary['sales_revenue'], number_format($summary['sales_orders']).' completed and paid orders', ''],
                ['Cost of goods sold', $summary['cogs'], 'Historical purchase cost multiplied by quantity', 'fund-kpi--dark'],
                ['Gross profit', $summary['gross_profit'], 'Sales revenue minus COGS', 'fund-kpi--positive'],
                ['Expenses', $summary['expenses'], number_format($summary['expense_count']).' recorded expenses', 'fund-kpi--negative'],
                ['Promotional giveaways', $summary['promotional_giveaway_cost'], number_format($summary['promotional_giveaway_orders']).' delivered giveaway/sample/gift orders; noncash', 'fund-kpi--negative'],
                ['Customer replacements', $summary['customer_replacement_cost'], number_format($summary['customer_replacement_orders']).' delivered replacements; noncash', 'fund-kpi--negative'],
                ['Historical purchases', $summary['historical_purchases'], number_format($summary['historical_purchase_count']).' backfilled invoice(s); no new stock', ''],
                ['Withdrawals', $summary['withdrawals'], number_format($summary['withdrawal_count']).' withdrawals in period', 'fund-kpi--negative'],
                ['Net profit', $summary['net_profit'], 'Gross profit minus expenses, giveaways and replacements', $summary['net_profit'] >= 0 ? 'fund-kpi--positive' : 'fund-kpi--negative'],
            ];
        @endphp
        @foreach($cards as [$label, $value, $hint, $variant])
            <div class="fund-kpi {{ $variant }}"><div class="fund-kpi__label">{{ $label }}</div><div class="fund-kpi__value">{{ number_format($value, 2) }} &#2547;</div><div class="fund-kpi__hint">{{ $hint }}</div></div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <section class="fund-panel h-100" aria-labelledby="recorded-ledger-heading">
                <h5 class="fund-section-title" id="recorded-ledger-heading">Recorded fund ledger</h5>
                <p class="text-muted small">Lifetime source breakdown of the accounting entries. A sale credit can appear before a courier payout reaches your bank or wallet.</p>
                <div class="table-responsive"><table class="table fund-table">
                    <thead><tr><th>Source</th><th>Direction</th><th class="text-end">Entries</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    @foreach($ledgerSources as $source)
                        <tr><td class="fund-source">{{ str_replace('_', ' ', $source->source) }}</td><td>{{ strtoupper($source->direction) }}</td><td class="text-end">{{ number_format($source->entries) }}</td><td class="text-end">{{ number_format($source->total, 2) }} &#2547;</td></tr>
                    @endforeach
                    <tr><th>Total in</th><td></td><td></td><th class="text-end">{{ number_format($total_in, 2) }} &#2547;</th></tr>
                    <tr><th>Total out</th><td></td><td></td><th class="text-end">{{ number_format($total_out, 2) }} &#2547;</th></tr>
                    <tr><th>Recorded balance</th><td></td><td></td><th class="text-end">{{ number_format($balance, 2) }} &#2547;</th></tr>
                    </tbody>
                </table></div>
                <small class="text-muted">COGS and giveaway cost affect profit; they are not additional fund withdrawals unless a separate payment was recorded.</small>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="fund-panel h-100" aria-labelledby="actual-money-heading">
                <h5 class="fund-section-title" id="actual-money-heading">Verified money on hand</h5>
                @if($latestMoneySnapshot)
                    <div class="fund-money-total">{{ number_format($latestMoneySnapshot->money_on_hand, 2) }} &#2547;</div>
                    <p class="text-muted small">Last counted {{ $latestMoneySnapshot->verified_at->format('d/m/Y h:i A') }} by {{ $latestMoneySnapshot->recorder?->name ?? 'Admin' }}. This is a dated snapshot, not an automatically updated balance.</p>
                    <dl class="fund-metric-list">
                        <div><dt>Cash</dt><dd>{{ number_format($latestMoneySnapshot->cash_balance, 2) }} &#2547;</dd></div>
                        <div><dt>Bank</dt><dd>{{ number_format($latestMoneySnapshot->bank_balance, 2) }} &#2547;</dd></div>
                        <div><dt>Mobile wallets</dt><dd>{{ number_format($latestMoneySnapshot->mobile_wallet_balance, 2) }} &#2547;</dd></div>
                        <div><dt>Other liquid accounts</dt><dd>{{ number_format($latestMoneySnapshot->other_liquid_balance, 2) }} &#2547;</dd></div>
                        <div><dt>Courier portal balance (separate)</dt><dd>{{ $latestMoneySnapshot->courier_reported_balance === null ? 'Not recorded' : number_format($latestMoneySnapshot->courier_reported_balance, 2).' ৳' }}</dd></div>
                    </dl>
                @else
                    <p class="text-muted">No verified money balance has been entered. The recorded fund balance above does not establish how much you can spend now.</p>
                @endif
                <p class="text-muted small mt-3">Count business money in each location once. Include money held in a personal account under the appropriate liquid account. Do not include stock, unpaid customer orders, or courier portal balances until received and available to use.</p>
                <form method="POST" action="{{ route('admin.fund.liquid-balances.store') }}">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $moneySnapshotToken) }}">
                    <div class="fund-money-grid">
                        @foreach(['cash_balance' => 'Cash counted', 'bank_balance' => 'Bank available', 'mobile_wallet_balance' => 'bKash / Nagad / other wallets', 'other_liquid_balance' => 'Other available liquid money'] as $field => $label)
                            <div><label for="{{ $field }}" class="form-label">{{ $label }} *</label><input id="{{ $field }}" type="number" name="{{ $field }}" min="0" max="9999999999.99" step="0.01" inputmode="decimal" value="{{ old($field) }}" class="form-control @error($field) is-invalid @enderror" required>@error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        @endforeach
                    </div>
                    <div class="mt-3"><label for="courier_reported_balance" class="form-label">Courier portal balance (optional, excluded from money on hand)</label><input id="courier_reported_balance" type="number" name="courier_reported_balance" min="0" max="9999999999.99" step="0.01" inputmode="decimal" value="{{ old('courier_reported_balance') }}" class="form-control @error('courier_reported_balance') is-invalid @enderror">@error('courier_reported_balance')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="mt-3"><label for="liquid_balance_note" class="form-label">Count / statement note</label><textarea id="liquid_balance_note" name="snapshot_note" rows="2" class="form-control @error('snapshot_note') is-invalid @enderror">{{ old('snapshot_note') }}</textarea>@error('snapshot_note')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-check my-3"><input class="form-check-input" type="checkbox" name="verified" value="1" id="liquid_balance_verified" required><label class="form-check-label" for="liquid_balance_verified">I checked each balance against cash and account statements; zero means verified zero.</label></div>
                    @error('verified')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn-primary">Record verified balances</button>
                </form>
            </section>
        </div>
    </div>

    <div class="fund-panel mb-4">
        <h5 class="fund-section-title">Verified money history</h5>
        <p class="text-muted small">Each row is a count at that time. These records do not change fund transactions or profit.</p>
        <div class="table-responsive"><table class="table fund-table">
            <thead><tr><th>Verified at</th><th class="text-end">Cash</th><th class="text-end">Bank</th><th class="text-end">Wallets</th><th class="text-end">Other</th><th class="text-end">Money on hand</th><th class="text-end">Courier separate</th><th>Recorded by / Note</th></tr></thead>
            <tbody>
            @forelse($moneySnapshots as $snapshot)
                <tr><td>{{ $snapshot->verified_at->format('d/m/Y h:i A') }}</td><td class="text-end">{{ number_format($snapshot->cash_balance, 2) }}</td><td class="text-end">{{ number_format($snapshot->bank_balance, 2) }}</td><td class="text-end">{{ number_format($snapshot->mobile_wallet_balance, 2) }}</td><td class="text-end">{{ number_format($snapshot->other_liquid_balance, 2) }}</td><td class="text-end fw-bold">{{ number_format($snapshot->money_on_hand, 2) }} &#2547;</td><td class="text-end">{{ $snapshot->courier_reported_balance === null ? '-' : number_format($snapshot->courier_reported_balance, 2) }}</td><td>{{ $snapshot->recorder?->name ?? 'Admin' }}<br><small class="text-muted">{{ $snapshot->note }}</small></td></tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted">No verified balances recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        {{ $moneySnapshots->links('pagination::bootstrap-4') }}
    </div>

    @if($summary['cost_fallback_lines'] || $summary['zero_cost_lines'])
        <div class="alert alert-warning">Cost review: {{ $summary['cost_fallback_lines'] }} order line(s) use current product cost because historical cost is missing, and {{ $summary['zero_cost_lines'] }} line(s) have zero/missing cost.</div>
    @endif
    @if($summary['promotional_fallback_lines'])
        <div class="alert alert-warning">Giveaway cost review: {{ $summary['promotional_fallback_lines'] }} line(s) use estimated current product cost, totaling {{ number_format($summary['promotional_estimated_cost'], 2) }} &#2547;.</div>
    @endif
    @if($summary['historical_purchase_count'])
        <div class="alert alert-info">Historical purchases are shown by purchase date. They do not change current inventory or automatically recalculate COGS on old orders. Review sold lines with missing saved cost separately.</div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-xl-4"><div class="fund-panel h-100"><h5 class="fund-section-title">Record Investment</h5>
            <form action="{{ route('admin.fund.add') }}" method="POST">@csrf
                <div class="mb-3"><label class="form-label">Investment type</label><select name="investment_type" class="form-select @error('investment_type') is-invalid @enderror" required>@unless($hasInitialInvestment)<option value="initial" @selected(old('investment_type') === 'initial')>Initial investment</option>@endunless<option value="additional" @selected(old('investment_type', $hasInitialInvestment ? 'additional' : '') === 'additional')>Additional investment</option></select>@error('investment_type')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label">Date</label><input type="date" name="transaction_date" value="{{ old('transaction_date', now()->toDateString()) }}" class="form-control @error('transaction_date') is-invalid @enderror" required>@error('transaction_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label">Amount</label><input type="number" name="amount" min="0.01" step="0.01" value="{{ old('amount') }}" class="form-control @error('amount') is-invalid @enderror" required>@error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label">Note</label><textarea name="note" rows="2" class="form-control">{{ old('note') }}</textarea></div><button class="btn btn-primary w-100">Save Investment</button>
            </form>
        </div></div>
        <div class="col-xl-4"><div class="fund-panel h-100"><h5 class="fund-section-title">Investment Totals</h5><dl class="fund-metric-list d-block">
            <div><dt>Initial investment</dt><dd>{{ number_format($summary['initial_investment'], 2) }} &#2547;</dd></div><div><dt>Additional investment</dt><dd>{{ number_format($summary['additional_investment'], 2) }} &#2547;</dd></div><div><dt>Total investment</dt><dd>{{ number_format($summary['total_investment'], 2) }} &#2547;</dd></div>
        </dl></div></div>
        <div class="col-xl-4"><div class="fund-panel h-100"><h5 class="fund-section-title">Record Withdrawal</h5><form action="{{ route('admin.fund.withdraw') }}" method="POST">@csrf
            <input type="hidden" name="idempotency_key" value="{{ $withdrawalToken }}">
            <div class="mb-3"><label class="form-label">Amount *</label><input type="number" name="amount" min="0.01" step="0.01" value="{{ old('amount') }}" class="form-control @error('amount') is-invalid @enderror" required>@error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="mb-3"><label class="form-label">Date *</label><input type="date" name="transaction_date" value="{{ old('transaction_date', now()->toDateString()) }}" class="form-control @error('transaction_date') is-invalid @enderror" required>@error('transaction_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="mb-3"><label class="form-label">Note / Reason</label><textarea name="note" rows="2" class="form-control">{{ old('note') }}</textarea></div><button class="btn btn-secondary w-100">Save Withdrawal</button>
        </form></div></div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-4"><div class="fund-panel h-100"><h5 class="fund-section-title">Sales Summary</h5><dl class="fund-metric-list d-block">
            <div><dt>Completed and paid orders</dt><dd>{{ number_format($summary['sales_orders']) }}</dd></div><div><dt>Sales revenue</dt><dd>{{ number_format($summary['sales_revenue'], 2) }} &#2547;</dd></div><div><dt>COGS</dt><dd>{{ number_format($summary['cogs'], 2) }} &#2547;</dd></div><div><dt>Gross profit</dt><dd>{{ number_format($summary['gross_profit'], 2) }} &#2547;</dd></div>
        </dl></div></div>
        <div class="col-lg-4"><div class="fund-panel h-100"><h5 class="fund-section-title">Expense Summary</h5><dl class="fund-metric-list d-block">
            <div><dt>Expense records</dt><dd>{{ number_format($summary['expense_count']) }}</dd></div><div><dt>Total expense</dt><dd>{{ number_format($summary['expenses'], 2) }} &#2547;</dd></div><div><dt>Source</dt><dd>Expenses module</dd></div>
        </dl></div></div>
        <div class="col-lg-4"><div class="fund-panel h-100"><h5 class="fund-section-title">Profit Summary</h5><dl class="fund-metric-list d-block">
            <div><dt>Gross profit</dt><dd>{{ number_format($summary['gross_profit'], 2) }} &#2547;</dd></div><div><dt>Expenses</dt><dd>- {{ number_format($summary['expenses'], 2) }} &#2547;</dd></div><div><dt>Promotional giveaways</dt><dd>- {{ number_format($summary['promotional_giveaway_cost'], 2) }} &#2547;</dd></div><div><dt>Customer replacements</dt><dd>- {{ number_format($summary['customer_replacement_cost'], 2) }} &#2547;</dd></div><div><dt>Net profit</dt><dd>{{ number_format($summary['net_profit'], 2) }} &#2547;</dd></div><div><dt>Formula</dt><dd>Revenue - COGS - expenses - giveaways - replacements</dd></div>
        </dl></div></div>
    </div>

    <div class="fund-panel mb-4"><h5 class="fund-section-title">Investment History</h5><div class="table-responsive"><table class="table fund-table"><thead><tr><th>Date</th><th>Type</th><th class="text-end">Amount</th><th>Note</th><th>Created by</th>@can('funds.edit')<th>Action</th>@endcan</tr></thead><tbody>
        @forelse($investments as $investment)<tr><td>{{ ($investment->transaction_date ?: $investment->created_at)->format('d/m/Y') }}</td><td>{{ ucfirst($investment->investment_type ?: 'initial') }}</td><td class="text-end">{{ number_format($investment->amount, 2) }} &#2547;</td><td>{{ $investment->note ?: '-' }}</td><td>{{ optional($investment->creator)->name ?: 'System' }}</td>@can('funds.edit')<td><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.fund.edit', $investment->id) }}">Edit</a></td>@endcan</tr>
        @empty<tr><td colspan="6" class="text-center text-muted">No investment found for this period.</td></tr>@endforelse
    </tbody></table></div>{{ $investments->links('pagination::bootstrap-4') }}</div>

    <div class="fund-panel mb-4">
        <div class="d-flex flex-wrap justify-content-between gap-2 align-items-center mb-2">
            <div><h5 class="fund-section-title mb-0">Transaction History</h5><small class="text-muted">Filtered by {{ $period['label'] }}</small></div>
            <div><strong>Lifetime In:</strong> {{ number_format($total_in, 2) }} &#2547; &nbsp; <strong>Lifetime Out:</strong> {{ number_format($total_out, 2) }} &#2547;</div>
        </div>
        <div class="table-responsive"><table class="table fund-table">
            <thead><tr><th>#</th><th>Date & Time</th><th>Type</th><th>Source</th><th class="text-end">Amount</th><th>Note / Reference</th><th>Created By</th>@canany(['funds.edit', 'funds.delete'])<th>Actions</th>@endcanany</tr></thead>
            <tbody>
            @forelse($transactions as $transaction)
                <tr>
                    <td>{{ ($transactions->firstItem() ?? 1) + $loop->index }}</td>
                    <td>{{ ($transaction->transaction_date ?: $transaction->created_at)->format('d/m/Y') }}<br><small class="text-muted">{{ $transaction->created_at?->format('h:i A') }}</small></td>
                    <td><span class="badge {{ $transaction->direction === 'in' ? 'bg-success' : 'bg-danger' }}">{{ strtoupper($transaction->direction) }}</span></td>
                    <td class="fund-source">{{ str_replace('_', ' ', $transaction->source) }}@if($transaction->investment_type)<br><small class="text-muted">{{ ucfirst($transaction->investment_type) }}</small>@endif</td>
                    <td class="text-end">{{ number_format($transaction->amount, 2) }} &#2547;</td>
                    <td>{{ $transaction->note ?: '-' }}</td>
                    <td>{{ optional($transaction->creator)->name ?: 'System' }}</td>
                    @canany(['funds.edit', 'funds.delete'])<td>@if($transaction->isManuallyEditable()) @can('funds.edit')<a class="btn btn-sm btn-outline-primary" href="{{ route('admin.fund.edit', $transaction->id) }}">Edit</a>@endcan @can('funds.delete')<form method="POST" action="{{ route('admin.fund.destroy', $transaction->id) }}" class="d-inline" onsubmit="return confirm('Delete this transaction?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>@endcan @else<span class="text-muted">System entry</span>@endif</td>@endcanany
                </tr>
            @empty<tr><td colspan="8" class="text-center text-muted">No transactions found for this period.</td></tr>@endforelse
            </tbody>
        </table></div>
        {{ $transactions->links('pagination::bootstrap-4') }}
    </div>
</div>
@endsection

@section('script')
<script>
    (function () {
        const mode = document.getElementById('fund-period-mode');
        const fields = { year: document.querySelector('[data-period-field="year"]'), month: document.querySelector('[data-period-field="month"]'), from: document.querySelector('[data-period-field="from"]'), to: document.querySelector('[data-period-field="to"]') };
        function syncFields() { Object.values(fields).forEach(field => field.style.display = 'none'); if (mode.value === 'year' || mode.value === 'month') fields.year.style.display = ''; if (mode.value === 'month') fields.month.style.display = ''; if (mode.value === 'custom') { fields.from.style.display = ''; fields.to.style.display = ''; } }
        mode.addEventListener('change', syncFields); syncFields();
    })();
</script>
@endsection
