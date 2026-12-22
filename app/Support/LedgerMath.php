<?php

namespace App\Support;

use App\Models\FinancialTransaction;
use Illuminate\Database\Eloquent\Builder;

class LedgerMath
{
    public const SIGNED_AMOUNT = "CASE WHEN transaction_type = 'income' THEN amount WHEN transaction_type = 'expense' THEN -amount WHEN direction = 'credit' THEN amount ELSE -amount END";

    public static function posted(): Builder
    {
        return FinancialTransaction::query()->where('financial_transactions.status', 'posted');
    }
}
