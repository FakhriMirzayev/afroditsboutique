<?php

namespace App\Services\Checkout;

use RuntimeException;

/** The order cannot be accepted as sent (inactive product, not enough stock). */
class OrderRejected extends RuntimeException
{
}
