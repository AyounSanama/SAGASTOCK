<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Coupe une longue liste en pages. Chaque liste d'une page a son propre nom dans l'adresse. */
final class ListPages
{
    public const SIZE = 20;

    /** La page demandée. Après la dernière page, on montre la dernière. */
    public static function of(Collection $rows, string $name): LengthAwarePaginator
    {
        $last = max(1, (int) ceil($rows->count() / self::SIZE));
        $page = min(LengthAwarePaginator::resolveCurrentPage($name), $last);

        return (new LengthAwarePaginator($rows->forPage($page, self::SIZE)->values(), $rows->count(), self::SIZE, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => $name,
        ]))->withQueryString()->fragment($name);
    }
}
