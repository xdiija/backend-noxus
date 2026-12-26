<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Registra quais linhas foram travadas com `lockForUpdate()` durante um
 * trecho do teste. Uma corrida real precisa de duas conexões e o PHPUnit usa
 * uma só, então o teste prova o mecanismo: a checagem de disponibilidade roda
 * depois de um `SELECT ... FOR UPDATE` na linha que decide (AGENTS.md, Data
 * integrity).
 */
trait RecordsRowLocks
{
    /**
     * Roda `$callback` e devolve as tabelas e ids travados, na ordem, como
     * "tabela#id".
     *
     * @return list<string>
     */
    protected function rowLocksDuring(callable $callback): array
    {
        $locks = [];

        DB::listen(function ($query) use (&$locks) {
            if (! str_ends_with(strtolower($query->sql), 'for update')) {
                return;
            }

            preg_match('/from `(\w+)`/', $query->sql, $table);
            $locks[] = $table[1].'#'.end($query->bindings);
        });

        $callback();

        return $locks;
    }
}
