<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\Order;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * E-mail de confirmation de commande. Le contexte ne contient que des scalaires et des tableaux :
 * il est sérialisé avec le message Messenger (jamais d'entité Doctrine).
 */
final class OrderConfirmationMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
    ) {
    }

    public function send(Order $order): void
    {
        $customer = $order->getCustomer();
        $address = $order->getShippingAddress();

        $lines = [];
        foreach ($order->getItems() as $item) {
            $lines[] = [
                'productName' => $item->getProductName(),
                'quantity' => $item->getQuantity(),
                'unitPriceInCents' => $item->getUnitPriceInCents(),
                'lineTotalInCents' => $item->getLineTotalInCents(),
            ];
        }

        $email = (new TemplatedEmail())
            ->to(new Address($customer->getEmail()))
            ->subject(\sprintf('Confirmation de votre commande %s', $order->getReference()))
            ->htmlTemplate('emails/order_confirmation.html.twig')
            ->textTemplate('emails/order_confirmation.txt.twig')
            ->context([
                'reference' => $order->getReference(),
                'placedAt' => ($order->getPlacedAt() ?? $order->getCreatedAt())->format('d/m/Y à H:i'),
                'lines' => $lines,
                'totalInCents' => $order->getTotalInCents(),
                'address' => null === $address ? null : [
                    'fullName' => $address->getFullName(),
                    'line1' => $address->getLine1(),
                    'line2' => $address->getLine2(),
                    'postalCode' => $address->getPostalCode(),
                    'city' => $address->getCity(),
                    'country' => $address->getCountry()?->label(),
                ],
            ]);

        $this->mailer->send($email);
    }
}
