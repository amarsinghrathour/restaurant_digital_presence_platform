<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkspaceOverviewController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $restaurants = $request->user()->restaurants()->orderBy('name')->get();
        abort_if($restaurants->isEmpty(), 403);

        $restaurant = $request->filled('restaurant')
            ? $restaurants->firstWhere('slug', $request->string('restaurant')->toString())
            : $restaurants->first();

        abort_unless($restaurant, 404);
        $restaurant->load([
            'categories' => fn ($query) => $query->orderBy('position')->orderBy('id')->with('menu'),
            'menus' => fn ($query) => $query->orderBy('position')->orderBy('id'),
            'items' => fn ($query) => $query->orderBy('name')->orderBy('id'),
        ]);

        return view('workspace', [
            'restaurants' => $restaurants,
            'restaurant' => $restaurant,
            'role' => $request->user()->restaurantRole($restaurant),
        ]);
    }
}
