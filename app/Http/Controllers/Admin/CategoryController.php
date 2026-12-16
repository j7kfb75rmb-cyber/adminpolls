<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\CategoryHasPollsException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\CategoryService;
use App\Support\Russian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories)
    {
    }

    public function index(): View
    {
        Gate::authorize('viewAny', Category::class);

        return view('admin.categories.index', [
            // withCount: один запрос вместо N+1; удалённые опросы не считаются
            'categories' => Category::withCount('polls')->orderBy('title')->paginate(20),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Category::class);

        return view('admin.categories.create');
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $this->categories->create($request->validated('title'));

        return redirect()->route('admin.categories.index')
            ->with('success', 'Категория успешно создана.');
    }

    public function edit(Category $category): View
    {
        Gate::authorize('update', $category);

        return view('admin.categories.edit', ['category' => $category]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $this->categories->update($category, $request->validated('title'));

        return redirect()->route('admin.categories.index')
            ->with('success', 'Категория успешно обновлена.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        Gate::authorize('delete', $category);

        try {
            $this->categories->delete($category);
        } catch (CategoryHasPollsException $e) {
            $word = Russian::plural($e->pollsCount, 'опрос', 'опроса', 'опросов');

            return redirect()->route('admin.categories.index')->with(
                'error',
                "Нельзя удалить категорию «{$category->title}»: в ней {$e->pollsCount} {$word} (включая удалённые)."
            );
        }

        return redirect()->route('admin.categories.index')
            ->with('success', 'Категория успешно удалена.');
    }
}
