<?php

declare(strict_types=1);

namespace App\Domains\Reconciliation\Enums;

enum ReconciliationMatchType: string
{
    case ExactDuplicate = 'exact_duplicate';
    case AmbiguousReference = 'ambiguous_reference';
    case FuzzySimilarity = 'fuzzy_similarity';
    case TransferPair = 'transfer_pair';
    case RefundPair = 'refund_pair';
    case NewCandidate = 'new_candidate';
}
