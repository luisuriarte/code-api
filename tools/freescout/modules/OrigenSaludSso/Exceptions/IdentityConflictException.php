<?php

namespace Modules\OrigenSaludSso\Exceptions;

/**
 * La identidad de Origen Salud no puede vincularse a un App\Customer sin
 * mezclar organizaciones distintas.
 */
class IdentityConflictException extends \RuntimeException
{
}
