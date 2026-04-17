<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Delete;
use App\Repository\ProductRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entité Product : représente un produit du terroir vendu sur la boutique.
 *
 * Configuration API Platform :
 *   - GET /api/products            : public (lecture du catalogue)
 *   - GET /api/products/{id}       : public (détail produit)
 *   - POST /api/products           : ROLE_ADMIN uniquement (création)
 *   - PUT /api/products/{id}       : ROLE_ADMIN uniquement (modification)
 *   - DELETE /api/products/{id}    : ROLE_ADMIN uniquement (suppression)
 *
 * Les groupes de sérialisation (product:read / product:write) permettent
 * de contrôler quels champs sont exposés en lecture et en écriture.
 */
#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'product')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Put(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
    normalizationContext: ['groups' => ['product:read']],
    denormalizationContext: ['groups' => ['product:write']],
)]
class Product
{
    // Identifiant auto-généré
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    #[Groups(['product:read'])]
    private ?int $id = null;

    // Nom commercial du produit
    #[ORM\Column(type: 'string', length: 150)]
    #[Assert\NotBlank(message: 'Le nom du produit est obligatoire.')]
    #[Assert\Length(min: 2, max: 150)]
    #[Groups(['product:read', 'product:write'])]
    private ?string $nom = null;

    // Catégorie technique (epicerie, fromage, vin, confiserie...)
    // Choices : valide que la valeur fait partie de la liste autorisée
    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\NotBlank(message: 'La catégorie est obligatoire.')]
    #[Assert\Choice(
        choices: ['epicerie', 'fromage', 'vin', 'confiserie'],
        message: 'Catégorie invalide. Valeurs autorisées : epicerie, fromage, vin, confiserie.'
    )]
    #[Groups(['product:read', 'product:write'])]
    private ?string $categorie = null;

    // Libellé affiché à l'utilisateur (ex: "Épicerie fine")
    #[ORM\Column(type: 'string', length: 100)]
    #[Assert\NotBlank]
    #[Groups(['product:read', 'product:write'])]
    private ?string $libelleCategorie = null;

    // Prix en euros (decimal pour éviter les pertes de précision flottante)
    // scale=2 = 2 chiffres après la virgule
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank(message: 'Le prix est obligatoire.')]
    #[Assert\Positive(message: 'Le prix doit être strictement positif.')]
    #[Groups(['product:read', 'product:write'])]
    private ?string $prix = null;

    // URL de l'image produit
    #[ORM\Column(type: 'string', length: 500)]
    #[Assert\NotBlank]
    #[Assert\Url(message: 'L\'image doit être une URL valide.')]
    #[Groups(['product:read', 'product:write'])]
    private ?string $image = null;

    // Description longue du produit (text = pas de limite stricte)
    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    #[Groups(['product:read', 'product:write'])]
    private ?string $description = null;

    // Région/ville d'origine
    #[ORM\Column(type: 'string', length: 100)]
    #[Assert\NotBlank]
    #[Groups(['product:read', 'product:write'])]
    private ?string $origine = null;

    // Conditionnement (250g, 75cl, etc.) - chaîne libre
    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\NotBlank]
    #[Groups(['product:read', 'product:write'])]
    private ?string $poids = null;

    // Stock disponible
    #[ORM\Column(type: 'integer')]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero(message: 'Le stock ne peut pas être négatif.')]
    #[Groups(['product:read', 'product:write'])]
    private int $stock = 0;

    // Date de création (auto-remplie dans le constructeur)
    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['product:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    // -------------------------------------------------------
    // Getters et setters classiques
    // -------------------------------------------------------

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): self
    {
        $this->nom = trim($nom);
        return $this;
    }

    public function getCategorie(): ?string
    {
        return $this->categorie;
    }

    public function setCategorie(string $categorie): self
    {
        $this->categorie = $categorie;
        return $this;
    }

    public function getLibelleCategorie(): ?string
    {
        return $this->libelleCategorie;
    }

    public function setLibelleCategorie(string $libelleCategorie): self
    {
        $this->libelleCategorie = $libelleCategorie;
        return $this;
    }

    public function getPrix(): ?string
    {
        return $this->prix;
    }

    public function setPrix(string $prix): self
    {
        $this->prix = $prix;
        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(string $image): self
    {
        $this->image = $image;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getOrigine(): ?string
    {
        return $this->origine;
    }

    public function setOrigine(string $origine): self
    {
        $this->origine = $origine;
        return $this;
    }

    public function getPoids(): ?string
    {
        return $this->poids;
    }

    public function setPoids(string $poids): self
    {
        $this->poids = $poids;
        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    public function setStock(int $stock): self
    {
        $this->stock = $stock;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
