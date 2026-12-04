<?php

declare(strict_types=1);

namespace App\Workflow;

/** Clés et valeurs du contexte passé à `Workflow::apply()` pour qualifier l'origine d'une transition. */
final class OrderTransitionContext
{
    public const SOURCE = 'source';
    public const SOURCE_FIXTURES = 'fixtures';
    public const SOURCE_PAYMENT = 'payment';
    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_EXPIRATION = 'expiration';
    public const ADMIN = 'admin';
    public const GATEWAY = 'gateway';
    public const TRANSACTION_ID = 'transaction_id';

    private function __construct()
    {
    }
}
