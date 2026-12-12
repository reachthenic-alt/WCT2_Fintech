<?php

namespace App\Http\Controllers;

use App\Exceptions\WalletException;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\User;
use App\Services\CategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request, CategoryService $categoryService): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $categoryService->ensureSystemCategories();

        $categories = Category::query()
            ->accessibleBy($user->id)
            ->withCount([
                'transactions' => fn ($query) => $query->where('user_id', $user->id),
                'budgets' => fn ($query) => $query->where('user_id', $user->id),
            ])
            ->orderBy('type')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'type' => $category->type->value,
                'type_label' => $category->type->label(),
                'icon' => $category->icon,
                'color' => $category->color,
                'is_system' => $category->is_system,
                'transactions_count' => $category->transactions_count,
                'budgets_count' => $category->budgets_count,
            ])
            ->values()
            ->all();

        return Inertia::render('Categories/Index', [
            'categories' => $categories,
        ]);
    }

    public function store(StoreCategoryRequest $request, CategoryService $categoryService): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        /** @var array{name: string, type: string, icon?: string|null, color?: string|null} $validated */
        $validated = $request->validated();

        try {
            $categoryService->createForUser($user, $validated);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['name' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Category created.']);

        return to_route('categories.index');
    }

    public function update(UpdateCategoryRequest $request, Category $category, CategoryService $categoryService): RedirectResponse
    {
        Gate::authorize('update', $category);

        /** @var array{name: string, icon?: string|null, color?: string|null} $validated */
        $validated = $request->validated();

        try {
            $categoryService->updateCategory($category, $validated);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['name' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Category updated.']);

        return to_route('categories.index');
    }

    public function destroy(Category $category, CategoryService $categoryService): RedirectResponse
    {
        Gate::authorize('delete', $category);

        try {
            $categoryService->deleteCategory($category);
        } catch (WalletException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['category' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Category deleted.']);

        return to_route('categories.index');
    }
}
