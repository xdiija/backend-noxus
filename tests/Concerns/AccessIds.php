<?php

namespace Tests\Concerns;

/**
 * Ids fixos dos perfis e menus criados por BuildsAccessFixtures (PHP 8.1 não
 * permite constantes em traits).
 */
final class AccessIds
{
    public const REGULAR_ROLE = 3;

    /** Menu-folha comum (/users), liberado ao Admin pelo AdminPermissionsSeeder. */
    public const USERS_MENU = 2;

    /** Menus-folha exclusivos do Noxus. */
    public const ROLES_MENU = 3;

    public const MENUS_MENU = 4;

    /** Menu-folha comum sem permissão para ninguém. */
    public const ANIMALS_MENU = 6;
}
