<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Exception\InsufficientStockException;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentProcessor;
use App\Payment\PaymentRedirect;
use App\Repository\ProductRepository;
use App\Service\OrderCanceller;
use App\Service\OrderTransitioner;
use App\Service\StockDecrementer;
use App\Workflow\OrderTransitionContext;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\WorkflowInterface;

/** Mapping exceptions -> PaymentOutcome, sans base de données (EntityManager, workflow et dépôt simulés). */
final class PaymentProcessorTest extends TestCase
{
    private WorkflowInterface&Stub $workflow;
    private Connection&Stub $connection;
    private ProductRepository&Stub $products;
    private PaymentGatewayInterface&Stub $gateway;
    private ?ManagerRegistry $registry = null;
    private PaymentProcessor $processor;

    protected function setUp(): void
    {
        $this->workflow = $this->createStub(WorkflowInterface::class);
        $this->connection = $this->createStub(Connection::class);
        $this->products = $this->createStub(ProductRepository::class);
        $this->gateway = $this->createStub(PaymentGatewayInterface::class);
        $this->construire();
    }

    /** Assemble le processeur avec les doublures courantes (à rappeler après avoir remplacé une doublure par un mock). */
    private function construire(): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $f) => $f());
        $em->method('getConnection')->willReturn($this->connection);

        $transitioner = new OrderTransitioner($em, $this->workflow);
        $this->processor = new PaymentProcessor(
            $this->gateway,
            $transitioner,
            new OrderCanceller($transitioner),
            new StockDecrementer($this->products, $em),
            $em,
            new NullLogger(),
            $this->registry,
        );
    }

    public function testConfirmRenvoiePaidEtTransmetLeContexteDePaiement(): void
    {
        $order = new Order(new User());
        $this->workflow = $this->createMock(WorkflowInterface::class);
        $this->construire();
        $this->workflow->method('can')->willReturn(true);
        $this->workflow->expects(self::once())->method('apply')->with(
            $order,
            'pay',
            [
                OrderTransitionContext::SOURCE => OrderTransitionContext::SOURCE_PAYMENT,
                OrderTransitionContext::GATEWAY => 'fake',
                OrderTransitionContext::TRANSACTION_ID => 'FAKE-1',
            ],
        );

        self::assertSame(PaymentOutcome::Paid, $this->processor->confirm($order, 'fake', 'FAKE-1'));
    }

    public function testConfirmTraduitUnStockInsuffisantEnOutOfStock(): void
    {
        $this->workflow->method('can')->willReturn(true);
        $this->workflow->method('apply')->willThrowException(new InsufficientStockException(['Flûte']));

        self::assertSame(PaymentOutcome::OutOfStock, $this->processor->confirm(new Order(new User()), 'fake', 'FAKE-1'));
    }

    public function testConfirmSurCommandeDejaPayeeEnBaseRenvoieAlreadyPaid(): void
    {
        $this->workflow->method('can')->willReturn(false);
        $this->connection->method('fetchOne')->willReturn('paid');

        self::assertSame(PaymentOutcome::AlreadyPaid, $this->processor->confirm(new Order(new User()), 'fake', 'FAKE-1'));
    }

    public function testConfirmSurCommandeAnnuleeEnBaseRenvoieNotPayable(): void
    {
        $this->workflow->method('can')->willReturn(false);
        $this->connection->method('fetchOne')->willReturn('cancelled');

        self::assertSame(PaymentOutcome::NotPayable, $this->processor->confirm(new Order(new User()), 'fake', 'FAKE-1'));
    }

    public function testAbandonAnnuleLaCommande(): void
    {
        $order = new Order(new User());
        $this->workflow = $this->createMock(WorkflowInterface::class);
        $this->construire();
        $this->workflow->method('can')->willReturn(true);
        $this->workflow->expects(self::once())->method('apply')->with($order, 'cancel');

        self::assertSame(PaymentOutcome::Cancelled, $this->processor->abandon($order));
    }

    public function testAbandonRefuseParLeWorkflowRenvoieNotPayable(): void
    {
        $this->workflow = $this->createMock(WorkflowInterface::class);
        $this->construire();
        $this->workflow->method('can')->willReturn(false);
        $this->workflow->expects(self::never())->method('apply');

        self::assertSame(PaymentOutcome::NotPayable, $this->processor->abandon(new Order(new User())));
    }

    public function testFailNAppliqueAucuneTransition(): void
    {
        $this->workflow = $this->createMock(WorkflowInterface::class);
        $this->construire();
        $this->workflow->expects(self::never())->method('apply');
        $this->workflow->expects(self::never())->method('can');

        $this->processor->fail(new Order(new User()));
    }

    public function testStartLeveUneExceptionSiUnProduitEstIndisponibleEtNAppellePasLaPasserelle(): void
    {
        $produit = (new Product())->setName('Hautbois')->setPriceInCents(10000)->setStock(1)->setIsActive(true);
        $order = new Order(new User());
        OrderItem::snapshot($order, $produit, 3);
        $this->products->method('findStocksByIds')->willReturn([$produit->getId()->toRfc4122() => 1]);
        $this->gateway = $this->createMock(PaymentGatewayInterface::class);
        $this->construire();
        $this->gateway->expects(self::never())->method('start');

        try {
            $this->processor->start($order);
            self::fail('Un stock insuffisant doit empêcher de démarrer le paiement.');
        } catch (InsufficientStockException $e) {
            self::assertSame(['Hautbois'], $e->getProductNames());
        }
    }

    public function testStartDelegueALaPasserelleQuandToutEstDisponible(): void
    {
        $produit = (new Product())->setName('Hautbois')->setPriceInCents(10000)->setStock(5)->setIsActive(true);
        $order = new Order(new User());
        OrderItem::snapshot($order, $produit, 2);
        $this->products->method('findStocksByIds')->willReturn([$produit->getId()->toRfc4122() => 5]);
        $this->gateway = $this->createMock(PaymentGatewayInterface::class);
        $this->construire();
        $this->gateway->method('getName')->willReturn('fake');
        $this->gateway->expects(self::once())->method('start')->with($order)->willReturn(new PaymentRedirect('/paiement-factice/x'));

        self::assertSame('/paiement-factice/x', $this->processor->start($order)->url);
    }

    private function conflitDeVerrou(string $classe): RetryableException
    {
        $driver = new class('verrou') extends \Exception implements DriverException {
            public function getSQLState(): ?string
            {
                return null;
            }
        };

        $exception = new $classe($driver, null);
        \assert($exception instanceof RetryableException);

        return $exception;
    }

    /** @return iterable<string, array{class-string<RetryableException>}> */
    public static function conflitsDeVerrou(): iterable
    {
        yield 'interblocage' => [DeadlockException::class];
        yield 'délai de verrou dépassé' => [LockWaitTimeoutException::class];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('conflitsDeVerrou')]
    public function testUnConflitDeVerrouPuisUnSuccesRenvoiePaidApresUnSeulResetDuManager(string $classe): void
    {
        $order = new Order(new User());
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn($order);
        $this->registry = $this->createMock(ManagerRegistry::class);
        $this->registry->expects(self::once())->method('resetManager');
        $this->registry->method('getManager')->willReturn($em);
        $this->workflow = $this->createMock(WorkflowInterface::class);
        $this->construire();
        $this->workflow->method('can')->willReturn(true);
        $appels = 0;
        $this->workflow->expects(self::exactly(2))->method('apply')->willReturnCallback(function () use (&$appels, $classe) {
            if (1 === ++$appels) {
                throw $this->conflitDeVerrou($classe);
            }

            return new Marking();
        });

        self::assertSame(PaymentOutcome::Paid, $this->processor->confirm($order, 'fake', 'FAKE-1'));
    }

    public function testUnConflitDeVerrouAuxDeuxEssaisRenvoieRetry(): void
    {
        $order = new Order(new User());
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn($order);
        $this->registry = $this->createMock(ManagerRegistry::class);
        $this->registry->expects(self::once())->method('resetManager');
        $this->registry->method('getManager')->willReturn($em);
        $this->workflow = $this->createMock(WorkflowInterface::class);
        $this->construire();
        $this->workflow->method('can')->willReturn(true);
        $this->workflow->expects(self::exactly(2))->method('apply')->willThrowException($this->conflitDeVerrou(DeadlockException::class));

        self::assertSame(PaymentOutcome::Retry, $this->processor->confirm($order, 'fake', 'FAKE-1'));
    }

    public function testSansRegistreUnConflitDeVerrouRenvoieRetryDirectementSansRetenter(): void
    {
        $this->workflow = $this->createMock(WorkflowInterface::class);
        $this->registry = null;
        $this->construire();
        $this->workflow->method('can')->willReturn(true);
        $this->workflow->expects(self::once())->method('apply')->willThrowException($this->conflitDeVerrou(LockWaitTimeoutException::class));

        self::assertSame(PaymentOutcome::Retry, $this->processor->confirm(new Order(new User()), 'fake', 'FAKE-1'));
    }
}
