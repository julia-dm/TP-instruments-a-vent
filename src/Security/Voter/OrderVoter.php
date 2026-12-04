<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const VIEW = 'ORDER_VIEW';
    public const CANCEL = 'ORDER_CANCEL';
    public const PAY = 'ORDER_PAY';

    public function __construct(
        #[Target('order_process')]
        private readonly WorkflowInterface $orderWorkflow,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::CANCEL, self::PAY], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || $subject->getCustomer()->getId()->toRfc4122() !== $user->getId()->toRfc4122()) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => true,
            self::CANCEL => OrderStatus::PendingPayment === $subject->getStatus() && $this->orderWorkflow->can($subject, 'cancel'),
            self::PAY => OrderStatus::PendingPayment === $subject->getStatus() && $this->orderWorkflow->can($subject, 'pay'),
            default => false,
        };
    }
}
