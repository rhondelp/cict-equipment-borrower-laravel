<?php

namespace App\Support;

use App\Models\BorrowTransaction;
use App\Models\ItemRequest;

final class BatchCode
{
    // B-YYYYMMDD-NNNN, numbered per day across requests and borrows (an approved batch keeps its request's code).
    // shortcut: two batches saved in the same instant can get the same number; add a unique sequence table if traffic grows.
    public static function next(): string
    {
        $prefix = 'B-'.now()->format('Ymd').'-';

        $last = collect([ItemRequest::class, BorrowTransaction::class])
            ->map(fn (string $model) => $model::where('batch_code', 'like', $prefix.'%')->max('batch_code'))
            ->filter()
            ->max();

        return $prefix.str_pad((string) ($last ? (int) substr($last, -4) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
