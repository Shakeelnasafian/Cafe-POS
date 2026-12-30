<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleRequest;
use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'category_id' => 'nullable|integer']);
        $query = Expense::query()
            ->when($filter['from'] ?? null, fn ($q, $v) => $q->where('spent_on', '>=', $v))
            ->when($filter['to'] ?? null, fn ($q, $v) => $q->where('spent_on', '<=', $v))
            ->when($filter['category_id'] ?? null, fn ($q, $v) => $q->where('expense_category_id', $v));
        $total = (float) (clone $query)->sum('amount');

        return ['total' => $total] + $query->with('category:id,name', 'user:id,name')->orderByDesc('spent_on')->orderByDesc('id')->paginate(50)->toArray();
    }

    public function store(Request $request)
    {
        $expense = Expense::create($this->input($request) + ['user_id' => $request->user()->id]);
        ActivityLog::record('expense.created', "Expense Rs {$expense->amount} for {$expense->category->name}", $expense);

        return response()->json(['data' => $expense], 201);
    }

    public function update(Request $request, Expense $expense)
    {
        $before = $expense->amount;
        $expense->update($this->input($request));
        ActivityLog::record('expense.updated', "Expense for {$expense->category()->value('name')}: Rs $before to Rs {$expense->amount}", $expense);

        return ['data' => $expense];
    }

    public function destroy(Expense $expense)
    {
        $expense->delete();
        ActivityLog::record('expense.deleted', "Deleted expense Rs {$expense->amount} of {$expense->spent_on}", $expense);

        return response()->noContent();
    }

    public function categories()
    {
        return ['data' => ExpenseCategory::withCount('expenses')->orderBy('name')->get()];
    }

    public function saveCategory(Request $request, ?ExpenseCategory $category = null)
    {
        $category ??= new ExpenseCategory;
        $category->fill($request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('expense_categories')->ignore($category)]]))->save();

        return ['data' => $category];
    }

    public function destroyCategory(ExpenseCategory $category)
    {
        if ($category->expenses()->exists()) {
            throw ValidationException::withMessages(['category' => 'This category has expenses. Rename it instead.']);
        }
        $category->delete();

        return response()->noContent();
    }

    private function input(Request $request): array
    {
        return $request->validate([
            'expense_category_id' => 'required|exists:expense_categories,id',
            'amount' => 'required|numeric|gt:0|max:999999999',
            'spent_on' => 'required|date|before_or_equal:today',
            'method' => ['required', Rule::in(StoreSaleRequest::PAYMENT_METHODS)],
            'description' => 'nullable|string|max:255',
        ]);
    }
}
