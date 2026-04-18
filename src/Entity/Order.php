<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entité Order : représente une commande passée par un utilisateur.
 *
 * Note : "order" est un mot réservé en SQL → on nomme la table "customer_order"
 * via #[ORM\Table(name: 'customer_order')].
 *
 * Endpoints API Platform :
 *   - GET /api/orders          : ROLE_USER (renvoie SES propres commandes via une stratégie côté controller)
 *   - GET /api/orders/{id}     : ROLE_USER (vérifier que l'order appartient à l'utilisateur)
 *   - POST /api/orders         : ROLE_USER (créer une commande à partir du panier)
 *
 * Important : la sécurité fine "l'utilisateur ne peut voir QUE ses propres commandes"
 * doit être ajoutée via un Voter ou un controller custom (pas géré nativement ici).
 */
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'customer_order')]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_USER')"),
        new Get(security: "is_granted('ROLE_USER') and object.getUser() == user"),
        new Post(security: "is_granted('ROLE_USER')"),
    ],
    normalizationContext: ['groups' => ['order:read']],
    denormalizationContext: ['groups' => ['order:write']],
)]
class Order
{
    // Identifiant auto-généré
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    #[Groups(['order:read'])]
    private ?int $id = null;

    // Numéro de commande lisible (ex: "CMD-1761938293000")
    // Généré dans le controller au moment de la création
    #[ORM\Column(type: 'string', length: 50, unique: true)]
    #[Groups(['order:read'])]
    private ?string $numero = null;

    // Utilisateur qui a passé la commande
    // ManyToOne : plusieurs commandes peuvent appartenir à un même user
    // nullable=false : une commande DOIT avoir un utilisateur
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Groups(['order:read'])]
    private ?User $user = null;

    // Adresse de livraison (snapshot au moment de la commande)
    // On ne référence pas une entité Address car l'adresse peut changer après commande
    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'L\'adresse de livraison est obligatoire.')]
    #[Groups(['order:read', 'order:write'])]
    private ?string $adresseLivraison = null;

    // Sous-total (somme des articles avant livraison)
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Groups(['order:read'])]
    private ?string $sousTotal = null;

    // Frais de livraison (0 si offerts à partir de 50€)
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Groups(['order:read'])]
    private ?string $fraisLivraison = '0.00';

    // Total TTC (sousTotal + fraisLivraison)
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Groups(['order:read'])]
    private ?string $total = null;

    // Statut de la commande
    #[ORM\Column(type: 'string', length: 30)]
    #[Assert\Choice(choices: ['en_attente', 'payee', 'expediee', 'livree', 'annulee'])]
    #[Groups(['order:read'])]
    private string $statut = 'en_attente';

    // Date de création de la commande
    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['order:read'])]
    private \DateTimeImmutable $createdAt;

    /**
     * ID de la session Stripe Checkout, rempli au moment de la création
     * de la session de paiement. Permet la réconciliation avec les webhooks.
     */
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $stripeSessionId = null;

    // Lignes de commande (relation OneToMany vers OrderItem)
    // cascade=persist : les OrderItem sont sauvegardés en même temps que l'Order
    // orphanRemoval=true : un OrderItem retiré de la collection est supprimé en BDD
    #[ORM\OneToMany(
        mappedBy: 'commande',
        targetEntity: OrderItem::class,
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    #[Groups(['order:read', 'order:write'])]
    private Collection $items;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
    }

    // -------------------------------------------------------
    // Getters et setters
    // -------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): ?string
    {
        return $this->numero;
    }

    public function setNumero(string $numero): self
    {
        $this->numero = $numero;
        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;
        return $this;
    }

    public function getAdresseLivraison(): ?string
    {
        return $this->adresseLivraison;
    }

    public function setAdresseLivraison(string $adresseLivraison): self
    {
        $this->adresseLivraison = $adresseLivraison;
        return $this;
    }

    public function getSousTotal(): ?string
    {
        return $this->sousTotal;
    }

    public function setSousTotal(string $sousTotal): self
    {
        $this->sousTotal = $sousTotal;
        return $this;
    }

    public function getFraisLivraison(): ?string
    {
        return $this->fraisLivraison;
    }

    public function setFraisLivraison(string $fraisLivraison): self
    {
        $this->fraisLivraison = $fraisLivraison;
        return $this;
    }

    public function getTotal(): ?string
    {
        return $this->total;
    }

    public function setTotal(string $total): self
    {
        $this->total = $total;
        return $this;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): self
    {
        $this->statut = $statut;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function addItem(OrderItem $item): self
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            // Synchronisation du côté inverse de la relation (bidirectionnelle)
            $item->setCommande($this);
        }
        return $this;
    }

    public function removeItem(OrderItem $item): self
    {
        if ($this->items->removeElement($item)) {
            // Coupure de la référence inverse pour éviter une référence orpheline
            if ($item->getCommande() === $this) {
                $item->setCommande(null);
            }
        }
        return $this;
    }
    public function getStripeSessionId(): ?string
    {
        return $this->stripeSessionId;
    }

    public function setStripeSessionId(?string $stripeSessionId): self
    {
        $this->stripeSessionId = $stripeSessionId;
        return $this;
    }






}
