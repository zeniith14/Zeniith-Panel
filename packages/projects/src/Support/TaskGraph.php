<?php

namespace Modules\Projects\Support;

/** Controllo dei cicli, per la gerarchia e per le dipendenze. */
final class TaskGraph
{
    /**
     * Vero se partendo da $from e seguendo gli archi si arriva a $target.
     *
     * @param  array<int, list<int>>  $edges  Per ogni nodo, quelli a cui punta.
     */
    public static function reaches(array $edges, int $from, int $target): bool
    {
        $queue = [$from];
        $seen = [];

        while ($queue !== []) {
            $node = array_pop($queue);

            if ($node === $target) {
                return true;
            }

            if (! isset($seen[$node])) {
                $seen[$node] = true;
                array_push($queue, ...($edges[$node] ?? []));
            }
        }

        return false;
    }
}
