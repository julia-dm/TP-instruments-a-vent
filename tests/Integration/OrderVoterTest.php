<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Security\Voter\OrderVoter;
use App\Workflow\OrderStatusMarkingStore;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Workflow\Marking;

final class OrderVoterTest extends KernelTestCase
{
    private function voter(): OrderVoter
    {
        return new OrderVoter(static::getContainer()->get('state_machine.order_process'));
    }

    private function jeton(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function commande(User $client, OrderStatus $statut): Order
    {
        $order = new Order($client);
        (new OrderStatusMarkingStore())->setMarking($order, new Marking([$statut->value => 1]));

        return $order;
    }

    /** @return iterable<string, array{OrderStatus}> */
    public static function tousLesStatuts(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tousLesStatuts')]
    public function testLeProprietairePeutVoirSaCommandeQuelQueSoitLeStatut(OrderStatus $statut): void
    {
        $client = new User();

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $this->voter()->vote($this->jeton($client), $this->commande($client, $statut), [OrderVoter::VIEW]),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tousLesStatuts')]
    public function testUnAutreClientNePeutNiVoirNiAnnuler(OrderStatus $statut): void
    {
        $order = $this->commande(new User(), $statut);
        $intrus = $this->jeton(new User());

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote($intrus, $order, [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote($intrus, $order, [OrderVoter::CANCEL]));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tousLesStatuts')]
    public function testAnnulationAutoriseeUniquementEnAttenteDePaiement(OrderStatus $statut): void
    {
        $client = new User();
        $attendu = OrderStatus::PendingPayment === $statut ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;

        self::assertSame(
            $attendu,
            $this->voter()->vote($this->jeton($client), $this->commande($client, $statut), [OrderVoter::CANCEL]),
            \sprintf('Annulation depuis « %s » : résultat inattendu.', $statut->value),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tousLesStatuts')]
    public function testPaiementAutoriseUniquementAuProprietaireEnAttenteDePaiement(OrderStatus $statut): void
    {
        $client = new User();
        $attendu = OrderStatus::PendingPayment === $statut ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;

        self::assertSame(
            $attendu,
            $this->voter()->vote($this->jeton($client), $this->commande($client, $statut), [OrderVoter::PAY]),
            \sprintf('Paiement depuis « %s » : résultat inattendu.', $statut->value),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tousLesStatuts')]
    public function testUnAutreClientNePeutJamaisPayer(OrderStatus $statut): void
    {
        $order = $this->commande(new User(), $statut);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote($this->jeton(new User()), $order, [OrderVoter::PAY]));
    }

    public function testUnVisiteurAnonymeNePeutPasPayer(): void
    {
        $order = $this->commande(new User(), OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote(new NullToken(), $order, [OrderVoter::PAY]));
    }

    public function testUnVisiteurAnonymeEstRefuse(): void
    {
        $order = $this->commande(new User(), OrderStatus::PendingPayment);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote(new NullToken(), $order, [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote(new NullToken(), $order, [OrderVoter::CANCEL]));
    }

    public function testLeVoteurSAbstientPourUnAttributOuUnSujetInconnu(): void
    {
        $client = new User();
        $jeton = $this->jeton($client);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter()->vote($jeton, $this->commande($client, OrderStatus::Paid), ['AUTRE']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter()->vote($jeton, new \stdClass(), [OrderVoter::VIEW]));
    }
}
