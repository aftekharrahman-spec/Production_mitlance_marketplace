<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function view(User $user, Invoice $invoice): bool
    {
        if ($invoice->user_id === $user->id || $invoice->counterparty_id === $user->id) {
            return true;
        }

        return $user->can(Permission::FinanceView->value);
    }
}
