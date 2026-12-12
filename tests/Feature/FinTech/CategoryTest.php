<?php

use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;

test('user can create, update, and delete their own custom category', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('categories.store'), [
        'name' => 'Campus Coffee',
        'type' => CategoryType::Expense->value,
        'color' => '#B45309',
    ])->assertRedirect(route('categories.index'));

    $category = Category::query()
        ->where('user_id', $user->id)
        ->where('name', 'Campus Coffee')
        ->firstOrFail();

    $this->actingAs($user)->patch(route('categories.update', $category), [
        'name' => 'Artisan Coffee',
        'color' => '#92400E',
    ])->assertRedirect(route('categories.index'));

    expect($category->refresh()->name)->toBe('Artisan Coffee');

    $this->actingAs($user)->delete(route('categories.destroy', $category))
        ->assertRedirect(route('categories.index'));

    expect(Category::query()->find($category->id))->toBeNull();
});

test('user cannot modify or delete system categories or another users categories', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $systemCategory = Category::factory()->system()->create(['name' => 'System Food']);
    $otherCategory = Category::factory()->create(['user_id' => $otherUser->id, 'name' => 'Private Tag']);

    $this->actingAs($user)
        ->patch(route('categories.update', $systemCategory), ['name' => 'Hacked'])
        ->assertForbidden();

    $this->actingAs($user)
        ->delete(route('categories.destroy', $systemCategory))
        ->assertForbidden();

    $this->actingAs($user)
        ->patch(route('categories.update', $otherCategory), ['name' => 'Hacked'])
        ->assertForbidden();

    $this->actingAs($user)
        ->delete(route('categories.destroy', $otherCategory))
        ->assertForbidden();
});

test('custom category with transactions cannot be deleted', function () {
    $user = User::factory()->create();
    $wallet = Wallet::factory()->create(['user_id' => $user->id, 'balance' => '500.00']);
    $category = Category::factory()->create(['user_id' => $user->id, 'type' => CategoryType::Expense]);

    Transaction::factory()->create([
        'user_id' => $user->id,
        'wallet_id' => $wallet->id,
        'category_id' => $category->id,
    ]);

    $this->actingAs($user)
        ->delete(route('categories.destroy', $category))
        ->assertSessionHasErrors('category');

    expect(Category::query()->find($category->id))->not->toBeNull();
});
