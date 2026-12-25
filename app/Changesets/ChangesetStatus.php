<?php

namespace App\Changesets;

enum ChangesetStatus: string
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Rejected = 'rejected';
    case Expired = 'expired';

    /** The records or the policy moved after the proposal, so nothing was written. */
    case Stale = 'stale';

    case Reverted = 'reverted';
}
