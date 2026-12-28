<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\Plan;
use App\Subscriptions\Length;

/** The date fields of a new period (view platform.partials.period-fields). */
trait ReadsPeriodForm
{
    protected function periodRules(): array
    {
        return [
            'starts_on' => 'required|date_format:Y-m-d',
            'ends' => 'required|in:plan,length,date,trial,never',
            'length_count' => 'nullable|required_if:ends,length|integer|min:1|max:1000',
            'length_unit' => 'nullable|required_if:ends,length|in:day,month,year',
            'ends_on' => 'nullable|required_if:ends,date|date_format:Y-m-d|after_or_equal:starts_on',
            'trial_days' => 'nullable|required_if:ends,trial|integer|min:1|max:365',
        ];
    }

    protected function periodMessages(): array
    {
        return [
            'ends_on.required_if' => 'Choose the last day.', 'ends_on.after_or_equal' => 'The last day cannot be before the first day.',
            'length_count.required_if' => 'Write how long.', 'trial_days.required_if' => 'Write how many days the trial lasts.',
        ];
    }

    /** @return array{startsOn: string, length: Length|string|null, kind: string, price: ?int} for SubscriptionManager::start() */
    protected function newPeriod(array $input, ?Plan $plan): array
    {
        $trial = $input['ends'] === 'trial';

        return [
            'startsOn' => $input['starts_on'],
            'length' => match ($input['ends']) {
                'length' => new Length((int) $input['length_count'], $input['length_unit']),
                'date' => $input['ends_on'],
                'trial' => new Length((int) $input['trial_days'], 'day'),
                'never' => null,
                default => $plan?->length() ?? Length::parse(config('platform.subscription.default_length')),
            },
            'kind' => $trial ? 'trial' : 'manual',
            'price' => $trial ? 0 : null,
        ];
    }
}
