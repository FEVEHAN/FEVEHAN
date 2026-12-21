<?php

namespace App\Domain\Invoicing;

use RuntimeException;

/** The integrator refused the invoice, could not be reached, or is not connected. */
class InvoiceException extends RuntimeException
{
    public static function notConnected(): self
    {
        return new self(__('e-Arşiv entegratörü bağlı değil; fatura numarasını elle kaydedin.'));
    }
}
