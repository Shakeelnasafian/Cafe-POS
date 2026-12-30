<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Extra;
use App\Services\RecipeService;
use Illuminate\Http\Request;

class ExtraController extends Controller
{
    public function index(RecipeService $recipes)
    {
        return ['data' => Extra::with('recipe.inventoryItem')->orderBy('name')->get()->map(fn ($e) => [
            ...$e->only('id', 'name', 'price', 'is_available', 'for_size', 'recipe_is_estimate'),
            'cost' => round($recipes->cost($e), 2),
            'has_recipe' => $e->recipe->isNotEmpty(),
        ])];
    }

    public function store(Request $request)
    {
        $extra = Extra::create($this->input($request));
        ActivityLog::record('extra.created', "Added extra {$extra->name}", $extra);

        return response()->json(['data' => $extra], 201);
    }

    public function update(Request $request, Extra $extra)
    {
        $extra->update($this->input($request));
        ActivityLog::record('extra.updated', "Updated extra {$extra->name}, Rs {$extra->price}", $extra);

        return ['data' => $extra];
    }

    public function destroy(Extra $extra)
    {
        $extra->delete();
        ActivityLog::record('extra.deleted', "Deleted extra {$extra->name}", $extra);

        return response()->noContent();
    }

    private function input(Request $request): array
    {
        return $request->validate(['name' => 'required|string|max:100', 'price' => 'required|numeric|min:0|max:9999999', 'is_available' => 'boolean', 'for_size' => 'nullable|string|max:60']);
    }
}
