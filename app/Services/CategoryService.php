<?php

namespace App\Services;

use App\Exceptions\CategoryHasPollsException;
use App\Models\Category;
use Illuminate\Database\QueryException;

class CategoryService
{
    public function create(string $title): Category
    {
        return Category::create(['title' => $title]);
    }

    public function update(Category $category, string $title): Category
    {
        $category->update(['title' => $title]);

        return $category;
    }

    /**
     * Удаление возможно, только если в категории нет опросов (включая удалённые).
     * Правило продублировано в БД: внешний ключ polls.category_id ON DELETE RESTRICT.
     *
     * @throws CategoryHasPollsException
     */
    public function delete(Category $category): void
    {
        $count = $this->pollsCount($category);

        if ($count > 0) {
            throw new CategoryHasPollsException($count);
        }

        try {
            $category->delete();
        } catch (QueryException $e) {
            // опрос могли добавить между проверкой и удалением — страхует FK
            if ($e->getCode() === '23000') {
                throw new CategoryHasPollsException(max(1, $this->pollsCount($category)));
            }

            throw $e;
        }
    }

    private function pollsCount(Category $category): int
    {
        return $category->polls()->withTrashed()->count();
    }
}
