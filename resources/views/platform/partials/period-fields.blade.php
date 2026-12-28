{{-- First day and how the period ends (App\Http\Controllers\Platform\ReadsPeriodForm). $start, $planText --}}
<div data-period-fields>
    <x-panel.field name="starts_on" label="First day" type="date" :value="$start" required />
    <x-panel.field name="ends" label="How long" :options="['plan' => $planText, 'length' => 'Other length', 'date' => 'Until a date', 'trial' => 'Free trial', 'never' => 'No end date']" />
    <div class="row" data-ends="length">
        <x-panel.field group="col-6 mb-3" name="length_count" label="Number" type="number" min="1" max="1000" />
        <x-panel.field group="col-6 mb-3" name="length_unit" label="Unit" :options="['day' => 'days', 'month' => 'months', 'year' => 'years']" value="month" />
    </div>
    <div data-ends="date"><x-panel.field name="ends_on" label="Last day" type="date" /></div>
    <div data-ends="trial"><x-panel.field name="trial_days" label="Trial days" type="number" min="1" max="365" /></div>
</div>
@include('platform.partials.period-script')
