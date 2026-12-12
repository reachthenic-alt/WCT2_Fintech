<?php

namespace App\Services;

use App\Enums\CategoryType;
use App\Exceptions\WalletException;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class CategoryService
{
    /**
     * Default system categories seeded for all users.
     *
     * @return list<array{name: string, type: CategoryType, icon: string, color: string}>
     */
    public function defaultCategories(): array
    {
        return [
            ['name' => 'Salary', 'type' => CategoryType::Income, 'icon' => 'briefcase', 'color' => '#059669'],
            ['name' => 'Freelance', 'type' => CategoryType::Income, 'icon' => 'laptop', 'color' => '#0D9488'],
            ['name' => 'Business', 'type' => CategoryType::Income, 'icon' => 'building-2', 'color' => '#0284C7'],
            ['name' => 'Other Income', 'type' => CategoryType::Income, 'icon' => 'sparkles', 'color' => '#16A34A'],

            ['name' => 'Food', 'type' => CategoryType::Expense, 'icon' => 'utensils', 'color' => '#EA580C'],
            ['name' => 'Transport', 'type' => CategoryType::Expense, 'icon' => 'car', 'color' => '#2563EB'],
            ['name' => 'Shopping', 'type' => CategoryType::Expense, 'icon' => 'shopping-bag', 'color' => '#9333EA'],
            ['name' => 'Education', 'type' => CategoryType::Expense, 'icon' => 'graduation-cap', 'color' => '#0891B2'],
            ['name' => 'Bills', 'type' => CategoryType::Expense, 'icon' => 'receipt', 'color' => '#DC2626'],
            ['name' => 'Entertainment', 'type' => CategoryType::Expense, 'icon' => 'film', 'color' => '#DB2777'],
            ['name' => 'Healthcare', 'type' => CategoryType::Expense, 'icon' => 'heart-pulse', 'color' => '#E11D48'],
            ['name' => 'Other', 'type' => CategoryType::Expense, 'icon' => 'circle-dot', 'color' => '#64748B'],
        ];
    }

    /**
     * Ensure system categories exist in the database.
     */
    public function ensureSystemCategories(): void
    {
        $existingSlugs = Category::query()
            ->whereNull('user_id')
            ->where('is_system', true)
            ->get(['type', 'slug'])
            ->map(fn (Category $category): string => $category->type->value.':'.$category->slug)
            ->all();

        $existingSet = array_flip($existingSlugs);

        foreach ($this->defaultCategories() as $definition) {
            $slug = Str::slug($definition['name']);
            $key = $definition['type']->value.':'.$slug;

            if (isset($existingSet[$key])) {
                continue;
            }

            Category::query()->create([
                'user_id' => null,
                'name' => $definition['name'],
                'slug' => $slug,
                'type' => $definition['type'],
                'icon' => $definition['icon'],
                'color' => $definition['color'],
                'is_system' => true,
            ]);
        }
    }

    /**
     * @return Collection<int, Category>
     */
    public function listForUser(User $user, ?CategoryType $type = null): Collection
    {
        $this->ensureSystemCategories();

        return Category::query()
            ->accessibleBy($user->id)
            ->when($type !== null, fn ($query) => $query->where('type', $type->value))
            ->orderByDesc('is_system')
            ->orderBy('type')
            ->orderBy('name')
            ->get();
    }

    public function getSystemCategory(string $slug, CategoryType $type): Category
    {
        $this->ensureSystemCategories();

        return Category::query()
            ->whereNull('user_id')
            ->where('is_system', true)
            ->where('type', $type->value)
            ->where('slug', $slug)
            ->firstOrFail();
    }

    /**
     * @param  array{name: string, type: string, icon?: string|null, color?: string|null}  $data
     */
    public function createForUser(User $user, array $data): Category
    {
        $type = CategoryType::from($data['type']);
        $baseSlug = Str::slug($data['name']);
        $slug = $baseSlug !== '' ? $baseSlug : 'category';

        $exists = Category::query()
            ->where('user_id', $user->id)
            ->where('type', $type->value)
            ->where('slug', $slug)
            ->exists();

        if ($exists) {
            throw new WalletException('You already have a category with that name for this type.');
        }

        return Category::query()->create([
            'user_id' => $user->id,
            'name' => trim($data['name']),
            'slug' => $slug,
            'type' => $type,
            'icon' => $data['icon'] ?? 'tag',
            'color' => $data['color'] ?? ($type === CategoryType::Income ? '#059669' : '#0F766E'),
            'is_system' => false,
        ]);
    }

    /**
     * @param  array{name: string, icon?: string|null, color?: string|null}  $data
     */
    public function updateCategory(Category $category, array $data): Category
    {
        if ($category->is_system || $category->user_id === null) {
            throw new WalletException('System categories cannot be modified.');
        }

        $slug = Str::slug($data['name']);
        $slug = $slug !== '' ? $slug : 'category';

        $duplicate = Category::query()
            ->where('user_id', $category->user_id)
            ->where('type', $category->type->value)
            ->where('slug', $slug)
            ->whereKeyNot($category->id)
            ->exists();

        if ($duplicate) {
            throw new WalletException('Another category with that name already exists.');
        }

        $category->update([
            'name' => trim($data['name']),
            'slug' => $slug,
            'icon' => $data['icon'] ?? $category->icon,
            'color' => $data['color'] ?? $category->color,
        ]);

        return $category->refresh();
    }

    public function deleteCategory(Category $category): void
    {
        if ($category->is_system || $category->user_id === null) {
            throw new WalletException('System categories cannot be deleted.');
        }

        if ($category->transactions()->exists()) {
            throw new WalletException('Cannot delete a category that has transactions. Reassign them first.');
        }

        if ($category->budgets()->exists()) {
            throw new WalletException('Cannot delete a category linked to an active budget.');
        }

        $category->delete();
    }
}
