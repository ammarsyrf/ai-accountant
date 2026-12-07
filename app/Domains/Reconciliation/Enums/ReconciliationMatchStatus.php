<?php

declare(strict_types=1);

namespace App\Domains\Reconciliation\Enums;

enum ReconciliationMatchStatus: string
{
    case NeedsReview = 'needs_review';
    case AutoMatched = 'auto_matched';
    case Approved = 'approved';
    case Resolved = 'resolved';
    case Rejected = 'rejected';
}
