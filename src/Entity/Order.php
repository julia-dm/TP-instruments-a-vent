<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Embeddable\ShippingAddress;
use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Clock\now;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: '`order`')]
#[ORM\UniqueConstraint(name: 'uniq_order_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_order_status', columns: ['status'])]
#[ORM\Index(name: 'idx_order_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'idx_order_customer_created_at', columns: ['customer_id', 'created_at'])]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** Format CMD-AAAAMMJJ-XXXXXXXX. */
    #[ORM\Column(length: 32)]
    private string $reference;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'orders')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $customer;

    #[ORM\Column(length: 20, enumType: OrderStatus::class, options: ['default' => 'cart'])]
    private OrderStatus $status;

    #[ORM\Column(options: ['unsigned' => true, 'default' => 0])]
    private int $totalInCents = 0;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'], orphanRemoval: true)]
    private Collection $items;

    /** Adresse de livraison copiée à la commande (snapshot) ; figée une fois la commande passée. */
    #[ORM\Embedded(class: ShippingAddress::class, columnPrefix: 'shipping_')]
    private ShippingAddress $shippingAddress;

    /** Date de passage de la commande (première entrée en `pending_payment`). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $placedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $customer)
    {
        $this->id = Uuid::v7();
        $this->createdAt = now();
        $this->updatedAt = $this->createdAt;
        $this->reference = \sprintf('CMD-%s-%s', $this->createdAt->format('Ymd'), strtoupper(bin2hex(random_bytes(4))));
        $this->customer = $customer;
        $this->status = OrderStatus::Cart;
        $this->items = new ArrayCollection();
        $this->shippingAddress = ShippingAddress::none();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getCustomer(): User
    {
        return $this->customer;
    }

    /** Le statut ne change que par le workflow `order_process` : pas de setter public. */
    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getTotalInCents(): int
    {
        return $this->totalInCents;
    }

    /**
     * Copie en lecture seule : les lignes ne s'ajoutent que par OrderItem::snapshot().
     *
     * @return list<OrderItem>
     */
    public function getItems(): array
    {
        return $this->items->getValues();
    }

    public function addItem(OrderItem $item): void
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('Une ligne ne peut être ajoutée qu\'à une commande au statut « cart ».');
        }
        if ($item->getOrder() !== $this) {
            throw new \LogicException('Cette ligne appartient à une autre commande.');
        }

        if (!$this->items->contains($item)) {
            $this->items->add($item);
        }
        $this->recalculateTotal();
    }

    /** Copie l'adresse de livraison dans la commande ; uniquement tant qu'elle est au statut « cart ». */
    public function shipTo(ShippingAddress $address): void
    {
        if (OrderStatus::Cart !== $this->status) {
            throw new \LogicException('L\'adresse de livraison ne peut être définie que sur une commande au statut « cart ».');
        }
        $this->shippingAddress = $address;
    }

    /** Null tant qu'aucune adresse n'a été copiée dans la commande. */
    public function getShippingAddress(): ?ShippingAddress
    {
        return null === $this->shippingAddress->getFullName() ? null : $this->shippingAddress;
    }

    public function getPlacedAt(): ?\DateTimeImmutable
    {
        return $this->placedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = now();
    }

    /**
     * Seul point d'écriture du statut, appelé uniquement par le marking store du workflow
     * `order_process` (App\Workflow\OrderStatusMarkingStore).
     */
    private function changeStatus(OrderStatus $status): void // @phpstan-ignore method.unused (appelée par une closure liée du marking store)
    {
        if (OrderStatus::PendingPayment === $status && null === $this->placedAt) {
            $this->placedAt = now();
        }
        $this->status = $status;
    }

    private function recalculateTotal(): void
    {
        $total = 0;
        foreach ($this->items as $item) {
            $total += $item->getLineTotalInCents();
        }
        $this->totalInCents = $total;
    }
}
