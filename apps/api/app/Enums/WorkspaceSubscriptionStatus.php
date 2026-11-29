<?php

namespace App\Enums;

enum WorkspaceSubscriptionStatus: string
{
    case Pending = 'pending';
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Canceled = 'canceled';
    case Expired = 'expired';

    public function potentiallyGrantsAccess(): bool
    {
        return in_array($this, [self::Trialing, self::Active], true);
    }
}
