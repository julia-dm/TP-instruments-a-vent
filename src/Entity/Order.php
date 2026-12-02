<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: '`order`')]
#[ORM\UniqueConstraint(name: 'uniq_order_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_order_status', columns: ['status'])]
#[ORM\Index(name: 'idx_order_created_at', columns: ['created_at'])]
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

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $customer)
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->reference = \sprintf('CMD-%s-%s', $this->createdAt->format('Ymd'), strtoupper(bin2hex(random_bytes(4))));
        $this->customer = $customer;
        $this->status = OrderStatus::Cart;
        $this->items = new ArrayCollection();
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

    /** @return Collection<int, OrderItem> */
    public function getItems(): Collection
    {
        return $this->items;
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
        $this->updatedAt = new \DateTimeImmutable();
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
