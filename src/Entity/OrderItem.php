<?php

namespace App\Entity;

use App\Repository\OrderItemRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entité OrderItem : représente une ligne de commande.
 *
 * Pourquoi figer le nom et le prix dans la ligne de commande ?
 *   - Si le prix d'un produit change après la commande, le total ne doit pas
 *     changer rétroactivement.
 *   - Si un produit est supprimé du catalogue, la commande historique reste
 *     consultable avec ses informations.
 *
 * Pas de #[ApiResource] : les OrderItem sont accessibles via la collection
 * "items" de l'entité Order, pas en tant que ressource autonome.
 */
#[ORM\Entity(repositoryClass: OrderItemRepository::class)]
#[ORM\Table(name: 'order_item')]
class OrderItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    #[Groups(['order:read'])]
    private ?int $id = null;

    // Commande parente (côté inverse de la relation OneToMany)
    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Order $commande = null;

    // Référence vers le produit (peut devenir null si produit supprimé)
    // SET NULL : si on supprime un produit, la ligne de commande garde son nom et prix
    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['order:read', 'order:write'])]
    private ?Product $product = null;

    // Snapshot du nom du produit au moment de la commande
    #[ORM\Column(type: 'string', length: 150)]
    #[Assert\NotBlank]
    #[Groups(['order:read', 'order:write'])]
    private ?string $nomProduit = null;

    // Snapshot du prix unitaire au moment de la commande
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    #[Groups(['order:read', 'order:write'])]
    private ?string $prixUnitaire = null;

    // Quantité commandée
    #[ORM\Column(type: 'integer')]
    #[Assert\NotBlank]
    #[Assert\Positive(message: 'La quantité doit être strictement positive.')]
    #[Groups(['order:read', 'order:write'])]
    private int $quantite = 1;

    // Sous-total de la ligne (prixUnitaire * quantite)
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Groups(['order:read'])]
    private ?string $sousTotal = null;

    // -------------------------------------------------------
    // Getters et setters
    // -------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCommande(): ?Order
    {
        return $this->commande;
    }

    public function setCommande(?Order $commande): self
    {
        $this->commande = $commande;
        return $this;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): self
    {
        $this->product = $product;
        // Si on associe un produit, on prend automatiquement son nom et son prix
        if ($product !== null) {
            $this->nomProduit = $product->getNom();
            $this->prixUnitaire = $product->getPrix();
        }
        return $this;
    }

    public function getNomProduit(): ?string
    {
        return $this->nomProduit;
    }

    public function setNomProduit(string $nomProduit): self
    {
        $this->nomProduit = $nomProduit;
        return $this;
    }

    public function getPrixUnitaire(): ?string
    {
        return $this->prixUnitaire;
    }

    public function setPrixUnitaire(string $prixUnitaire): self
    {
        $this->prixUnitaire = $prixUnitaire;
        // Recalcul automatique du sous-total
        $this->recalculerSousTotal();
        return $this;
    }

    public function getQuantite(): int
    {
        return $this->quantite;
    }

    public function setQuantite(int $quantite): self
    {
        $this->quantite = $quantite;
        // Recalcul automatique du sous-total
        $this->recalculerSousTotal();
        return $this;
    }

    public function getSousTotal(): ?string
    {
        return $this->sousTotal;
    }

    /**
     * Recalcule le sous-total à partir du prix unitaire et de la quantité.
     * Utilise bcmul pour une multiplication décimale précise (évite les soucis
     * de virgule flottante avec les décimaux).
     */
    private function recalculerSousTotal(): void
    {
        if ($this->prixUnitaire !== null && $this->quantite > 0) {
            $this->sousTotal = bcmul($this->prixUnitaire, (string) $this->quantite, 2);
        }
    }
}
