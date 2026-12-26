<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Voluntário inativo passa de `0` para `2`, o `Status::INACTIVE` usado pelos
 * outros cadastros (nxb-92). A coluna continua `tinyint(1)`: o MySQL guarda
 * `2` nela, e trocar o tipo exigiria `doctrine/dbal`, que o projeto não tem.
 * Só o valor `0` muda; `1` e as outras colunas ficam como estão.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('volunteers')->where('status', 0)->update(['status' => 2]);
    }

    public function down(): void
    {
        DB::table('volunteers')->where('status', 2)->update(['status' => 0]);
    }
};
