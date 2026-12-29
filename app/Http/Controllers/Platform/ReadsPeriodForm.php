<?php

namespace App\Http\Controllers\Platform;

use App\Models\Platform\Plan;
use App\Models\Platform\Subscription;
use App\Subscriptions\Length;
use Illuminate\Validation\ValidationException;

/**
 * The date fields of a period (view platform.partials.period-fields). System staff give the
 * plan's normal length; a free trial, no end date and any other length are for system admins.
 */
trait ReadsPeriodForm
{
    protected function periodRules(): array
    {
        return [
            'starts_on' => 'required|date_format:Y-m-d',
            'ends' => $this->endsRule('plan,length,date,trial,never'),
            'length_count' => 'nullable|required_if:ends,length|integer|min:1|max:1000',
            'length_unit' => 'nullable|required_if:ends,length|in:day,month,year',
            'ends_on' => 'nullable|required_if:ends,date|date_format:Y-m-d|after_or_equal:starts_on',
            'trial_days' => 'nullable|required_if:ends,trial|integer|min:1|max:365',
        ];
    }

    protected function periodMessages(): array
    {
        return [
            'ends.in' => 'Only a system admin can choose another length than the plan\'s.',
            'ends_on.required_if' => 'Choose the last day.', 'ends_on.after_or_equal' => 'The last day cannot be before the first day.',
            'length_count.required_if' => 'Write how long.', 'trial_days.required_if' => 'Write how many days the trial lasts.',
        ];
    }

    protected function endsRule(string $choices): string
    {
        return 'required|in:'.($this->me()->isAdmin() ? $choices : 'plan');
    }

    protected function normalLength(?Plan $plan): Length
    {
        return $plan?->length() ?? Length::parse(config('platform.subscription.default_length'));
    }

    /** What system staff may correct: never more days than the plan's normal length, or than the period has already. */
    protected function checkCorrection(Subscription $period, string $startsOn, ?string $endsOn, int $graceDays): void
    {
        if ($this->me()->isAdmin()) {
            return;
        }
        $problems = [];
        $longest = max($this->normalLength($period->plan)->after($startsOn), $startsOn < $period->starts_on ? '' : (string) $period->ends_on);
        if ($period->ends_on === null ? $endsOn !== null && $endsOn > $longest : $endsOn === null || $endsOn > $longest) {
            $problems['ends_on'] = 'Only a system admin can make a period longer than the plan\'s normal length.';
        }
        if ($graceDays > $period->grace_days) {
            $problems['grace_days'] = 'Only a system admin can give more extra days.';
        }
        if ($problems) {
            throw ValidationException::withMessages($problems);
        }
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
                default => $this->normalLength($plan),
            },
            'kind' => $trial ? 'trial' : 'manual',
            'price' => $trial ? 0 : null,
        ];
    }
}
