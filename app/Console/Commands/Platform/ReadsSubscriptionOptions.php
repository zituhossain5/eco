<?php

namespace App\Console\Commands\Platform;

use App\Models\Platform\Merchant;
use App\Models\Platform\Plan;
use App\Subscriptions\Length;
use App\Subscriptions\StoreStatus;
use App\Subscriptions\SubscriptionManager;
use App\Subscriptions\SubscriptionProblem;
use Closure;

/** Reads the dates, plan and store of the subscription commands; wrong input is a SubscriptionProblem. */
trait ReadsSubscriptionOptions
{
    /** Runs the change and prints a problem as one line instead of a stack trace. */
    protected function guarded(Closure $change): int
    {
        try {
            return $change() ?? self::SUCCESS;
        } catch (SubscriptionProblem $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    protected function store(string $slug): Merchant
    {
        return Merchant::where('slug', $slug)->first() ?? throw new SubscriptionProblem("No store called {$slug}.");
    }

    protected function planOption(): ?Plan
    {
        $name = $this->option('plan');

        return $name === null ? null : (Plan::where('name', $name)->first()
            ?? throw new SubscriptionProblem("No plan called \"{$name}\". See them with: php artisan platform:plan"));
    }

    protected function lengthOption(string $option = 'length'): ?Length
    {
        $text = $this->option($option);

        return $text === null ? null : (Length::parse($text)
            ?? throw new SubscriptionProblem("\"{$text}\" is not a length. Write it like \"1 year\", \"6 months\" or \"14 days\"."));
    }

    protected function dateOption(string $option): ?string
    {
        return $this->option($option) === null ? null : SubscriptionManager::day($this->option($option));
    }

    /**
     * The first period of a store, as arguments for SubscriptionManager::start():
     * from today for the plan's length unless the options say otherwise.
     */
    protected function newPeriod(): array
    {
        $this->onlyOne('length', 'end', 'no-end', 'trial');
        $plan = $this->planOption();
        $start = $this->dateOption('start') ?? StoreStatus::today();
        $end = $this->dateOption('end');
        if ($end !== null && $end < $start) {
            throw new SubscriptionProblem("The end date {$end} is before the start date {$start}.");
        }
        $trial = $this->lengthOption('trial');

        return [
            'startsOn' => $start,
            'length' => $this->option('no-end') ? null
                : $trial ?? $end ?? $this->lengthOption() ?? $plan?->length() ?? Length::parse(config('platform.subscription.default_length')),
            'plan' => $plan,
            'price' => $trial ? 0 : null,
            'kind' => $trial ? 'trial' : 'manual',
        ];
    }

    protected function onlyOne(string ...$options): void
    {
        $used = array_filter($options, fn ($option) => $this->option($option));
        if (count($used) > 1) {
            throw new SubscriptionProblem('Use only one of --'.implode(', --', $used).'.');
        }
    }

    protected function describe(StoreStatus $status): string
    {
        $dates = $status->period ? ", from {$status->period->starts_on} ".($status->coveredUntil ? "until {$status->coveredUntil}" : "without an end date") : '';
        $grace = $status->period?->grace_days ? " + {$status->period->grace_days} extra days" : '';

        return "{$status->merchant->name}: {$status->state->label()}{$dates}{$grace}. Plan: ".($status->period?->plan?->name ?? 'none (everything)').'.';
    }
}
