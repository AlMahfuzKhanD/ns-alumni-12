<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountCategory;
use App\Support\RecordActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccountCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(AccountCategory::orderBy('category_type')->orderBy('category_name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_name' => ['required', 'string', 'max:100', Rule::unique('account_categories')->where('category_type', $request->input('category_type'))],
            'category_type' => ['required', Rule::in(['income', 'expense'])],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $category = DB::transaction(function () use ($request, $data): AccountCategory {
            $category = AccountCategory::create([...$data, 'status' => true]);
            RecordActivity::add($request, 'accounting', 'category_created', null, ['category_id' => $category->id, ...$data]);

            return $category;
        });

        return response()->json($category, 201);
    }

    public function update(Request $request, AccountCategory $category): JsonResponse
    {
        $data = $request->validate([
            'category_name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('account_categories')->where('category_type', $category->category_type)->ignore($category->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'boolean'],
        ]);
        DB::transaction(function () use ($request, $category, $data): void {
            $before = $category->only(array_keys($data));
            $category->update($data);
            RecordActivity::add($request, 'accounting', 'category_updated', $before, ['category_id' => $category->id, ...$data]);
        });

        return response()->json($category->fresh());
    }
}
