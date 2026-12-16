<?php

namespace App\Services;

class ResponseFilter
{
    /**
     * Единые фильтры ответов для списка, CSV и статистики.
     * Работает и с Eloquent-, и с обычным Query Builder ($prefix — псевдоним таблицы).
     */
    public function apply($query, array $filters, string $prefix = '')
    {
        return $query
            ->when($filters['short_link_id'] ?? null, fn ($q, $id) => $q->where($prefix.'short_link_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where($prefix.'submitted_at', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where($prefix.'submitted_at', '<=', $date))
            ->when($filters['suspicious'] ?? false, fn ($q) => $q->where($prefix.'is_suspicious', true));
    }
}