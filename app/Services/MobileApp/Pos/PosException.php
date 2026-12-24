<?php

namespace App\Services\MobileApp\Pos;

use DomainException;

/**
 * A cashier action the POS refuses (empty cart, out of stock, unknown product...).
 * The message is shown to the cashier as is.
 */
class PosException extends DomainException {}
