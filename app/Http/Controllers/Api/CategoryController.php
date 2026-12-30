<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index()
    {
        return ['data' => Category::withCount('products')->orderBy('sort')->orderBy('name')->get()];
    }

    public function store(Request $request)
    {
        return response()->json(['data' => Category::create($this->input($request))], 201);
    }

    public function update(Request $request, Category $category)
    {
        $category->update($this->input($request, $category));

        return ['data' => $category];
    }

    public function destroy(Category $category)
    {
        if ($category->products()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['category' => 'This category has products, including archived ones. Rename it instead.']);
        }
        $category->delete();

        return response()->noContent();
    }

    private function input(Request $request, ?Category $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories')->ignore($category)],
            'sort' => 'integer|min:0|max:9999',
        ]);
    }
}
