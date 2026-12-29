<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class Pagination
{
    /** @return array<string, int> */
    public static function meta(LengthAwarePaginator $page): array
    {
        return [
            'page' => $page->currentPage(),
            'limit' => $page->perPage(),
            'total' => $page->total(),
            'total_pages' => $page->lastPage(),
        ];
    }
}
