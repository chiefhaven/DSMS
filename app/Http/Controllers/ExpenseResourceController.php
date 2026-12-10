<?php

namespace App\Http\Controllers;

use App\Models\Expense;

class ExpenseResourceController extends ExpenseController
{
    public function show(Expense $expense)
    {
        return $this->showPage($expense);
    }
}
