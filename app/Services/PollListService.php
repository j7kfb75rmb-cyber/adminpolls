<?php

namespace App\Services;

use App\Models\Poll;
use App\Support\Sql;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class PollListService
{
    public const PER_PAGE = 10;

    public const SORTS = ['created_desc', 'created_asc', 'responses_desc', 'responses_asc'];

    /**
     * @param array{category_id:?int,status:?string,search:?string,sort:string} $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Poll::query()
            ->with('category')                              // без N+1
            ->withCount(['questions', 'responses'])
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where('title', 'like', '%'.Sql::escapeLike($search).'%'));

        match ($filters['sort'] ?? 'created_desc') {
            'created_asc' => $query->orderBy('created_at')->orderBy('id'),
            'responses_desc' => $query->orderByDesc('responses_count')->orderByDesc('id'),
            'responses_asc' => $query->orderBy('responses_count')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        // фильтры остаются в ссылках пагинации
        return $query->paginate(self::PER_PAGE)->withQueryString();
    }

    /** Удалённые опросы: только просмотр, без восстановления. */
    public function paginateTrashed(): LengthAwarePaginator
    {
        return Poll::onlyTrashed()
            ->with('category')
            ->withCount(['questions', 'responses'])
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }
}