<?php

namespace App\Subscriptions;

use RuntimeException;

/** A change that is not allowed; the message is written for the person who asked for it. */
class SubscriptionProblem extends RuntimeException
{
}
