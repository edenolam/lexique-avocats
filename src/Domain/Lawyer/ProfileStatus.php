<?php

declare(strict_types=1);

namespace App\Domain\Lawyer;

enum ProfileStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Published = 'published';
    case Rejected = 'rejected';
}
