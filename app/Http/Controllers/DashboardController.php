<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CategoryService;
use App\Services\DashboardService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        DashboardService $dashboardService,
        WalletService $walletService,
        CategoryService $categoryService,
    ): Response {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $walletService->ensurePrimaryWallet($user);
        $categories = $categoryService->listForUser($user);

        return Inertia::render('Dashboard', [
            'summary' => $dashboardService->summary($user),
            'categories' => $categories->map(fn ($c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type->value,
                'color' => $c->color,
                'icon' => $c->icon,
            ])->values()->all(),
        ]);
    }
}
