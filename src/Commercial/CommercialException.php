<?php

declare(strict_types=1);

namespace OrigenSalud\Commercial;

use RuntimeException;

/** Error de dominio comercial. Nunca expone mensajes internos al navegador. */
final class CommercialException extends RuntimeException
{
}
