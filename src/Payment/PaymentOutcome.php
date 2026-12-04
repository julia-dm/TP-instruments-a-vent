<?php

declare(strict_types=1);

namespace App\Payment;

enum PaymentOutcome
{
    case Paid;
    case AlreadyPaid;
    case OutOfStock;
    case NotPayable;
    case Cancelled;
    /** Interblocage ou délai de verrou, même après une nouvelle tentative : à retenter par le client. */
    case Retry;
}
