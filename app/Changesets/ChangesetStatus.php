<?php

namespace App\Changesets;

enum ChangesetStatus: string
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Rejected = 'rejected';
    case Expired = 'expired';

    /** Taken back by the person it was proposed for, before anybody reviewed it. */
    case Withdrawn = 'withdrawn';

    /** The records or the policy moved after the proposal, so nothing was written. */
    case Stale = 'stale';

    case Reverted = 'reverted';
}
