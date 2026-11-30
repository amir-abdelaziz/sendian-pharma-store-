<?php

namespace App\Exceptions;

use RuntimeException;

/** The cart no longer matches what the buyer last reviewed (price, stock or availability changed). */
class CheckoutChangedException extends RuntimeException
{
    /** @param list<array<string, mixed>> $changes */
    public function __construct(public readonly array $changes)
    {
        parent::__construct(__('Some items changed since you last reviewed your cart. Please review the changes before placing the order.'));
    }
}
