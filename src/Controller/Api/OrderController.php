<?php

namespace App\Controller\Api;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\User;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Service\InputSanitizer;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Controller des commandes : création depuis le panier + historique utilisateur.
 *
 * Endpoints :
 *   - POST /api/orders/checkout : valide le panier et crée la commande
 *   - GET  /api/orders/mine     : liste des commandes de l'utilisateur connecté
 *
 * Tous les endpoints exigent ROLE_USER (utilisateur connecté).
 */
#[Route('/api/orders', name: 'api_orders_')]
class OrderController extends AbstractController
{
    // Seuil de livraison gratuite (cohérent avec le front)
    private const SEUIL_LIVRAISON_OFFERTE = 50.00;
    // Frais de livraison par défaut
    private const FRAIS_LIVRAISON = 5.00;

    public function __construct(
        private ManagerRegistry $registry,
        private InputSanitizer $sanitizer,
        private ProductRepository $productRepository,
        private OrderRepository $orderRepository,
    ) {
    }

    /**
     * Crée une commande à partir d'un panier reçu en JSON.
     *
     * Format attendu :
     * {
     *   "adresseLivraison": "15 rue des Lilas, 31000 Toulouse",
     *   "items": [
     *     { "productId": 1, "quantite": 2 },
     *     { "productId": 3, "quantite": 1 }
     *   ]
     * }
     *
     * Le serveur :
     *   1. Vérifie que les produits existent et ont du stock
     *   2. Recalcule les prix côté serveur (jamais faire confiance au front pour le prix !)
     *   3. Crée la commande + les lignes
     *   4. Décrémente le stock
     *   5. Renvoie la commande créée
     */
    #[Route('/checkout', name: 'checkout', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function checkout(Request $request): JsonResponse
    {
        // Récupération de l'utilisateur connecté (via le token JWT)
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Authentification requise.'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        // Décodage du JSON
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Payload JSON invalide.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Sanitization de l'adresse de livraison
        $adresse = $this->sanitizer->sanitizeString((string) ($data['adresseLivraison'] ?? ''), 500);
        if ($adresse === '') {
            return $this->json(['error' => 'L\'adresse de livraison est obligatoire.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Validation du panier
        $items = $data['items'] ?? [];
        if (!is_array($items) || count($items) === 0) {
            return $this->json(['error' => 'Le panier est vide.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Création de la commande
        $commande = new Order();
        $commande->setUser($user);
        $commande->setAdresseLivraison($adresse);
        // Numéro unique basé sur le timestamp + ID utilisateur (lisible)
        $commande->setNumero('CMD-' . time() . '-' . $user->getId());

        // Itération sur les items envoyés
        $sousTotal = '0.00';
        $manager = $this->registry->getManager();

        foreach ($items as $itemData) {
            // Validation des champs reçus
            $productId = (int) ($itemData['productId'] ?? 0);
            $quantite = (int) ($itemData['quantite'] ?? 0);

            if ($productId <= 0 || $quantite <= 0) {
                return $this->json(['error' => 'Données d\'article invalides.'], JsonResponse::HTTP_BAD_REQUEST);
            }

            // Récupération du produit en base
            $produit = $this->productRepository->find($productId);
            if (!$produit) {
                return $this->json(
                    ['error' => "Produit introuvable (id: $productId)."],
                    JsonResponse::HTTP_BAD_REQUEST
                );
            }

            // Vérification du stock
            if ($produit->getStock() < $quantite) {
                return $this->json(
                    ['error' => "Stock insuffisant pour {$produit->getNom()} (demandé : $quantite, disponible : {$produit->getStock()})."],
                    JsonResponse::HTTP_CONFLICT
                );
            }

            // Création de la ligne de commande (snapshot des infos produit)
            $ligne = new OrderItem();
            // setProduct() copie automatiquement nom + prix unitaire (cf. OrderItem)
            $ligne->setProduct($produit);
            $ligne->setQuantite($quantite);
            $commande->addItem($ligne);

            // Cumul du sous-total (avec bcmath pour éviter les soucis de float)
            $sousTotal = bcadd($sousTotal, $ligne->getSousTotal(), 2);

            // Décrémentation du stock du produit
            $produit->setStock($produit->getStock() - $quantite);
        }

        // Calcul des frais de livraison
        $fraisLivraison = bccomp($sousTotal, (string) self::SEUIL_LIVRAISON_OFFERTE, 2) >= 0
            ? '0.00'
            : number_format(self::FRAIS_LIVRAISON, 2, '.', '');

        // Calcul du total
        $total = bcadd($sousTotal, $fraisLivraison, 2);

        $commande->setSousTotal($sousTotal);
        $commande->setFraisLivraison($fraisLivraison);
        $commande->setTotal($total);

        // Persistance en base (la cascade persist sauvegarde aussi les OrderItem)
        $manager->persist($commande);
        $manager->flush();

        // Réponse : on renvoie un récap simple
        return $this->json([
            'message' => 'Commande créée avec succès.',
            'numero' => $commande->getNumero(),
            'sousTotal' => $commande->getSousTotal(),
            'fraisLivraison' => $commande->getFraisLivraison(),
            'total' => $commande->getTotal(),
            'statut' => $commande->getStatut(),
            'createdAt' => $commande->getCreatedAt()->format('Y-m-d H:i:s'),
        ], JsonResponse::HTTP_CREATED);
    }

    /**
     * Liste les commandes de l'utilisateur connecté.
     * Utilisé pour la page "Mon compte" → onglet "Mes commandes".
     */
    #[Route('/mine', name: 'mine', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function mesCommandes(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Authentification requise.'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        // Récupération via la méthode personnalisée du repository
        $commandes = $this->orderRepository->findByUserOrdered($user);

        // Sérialisation manuelle pour contrôler exactement les champs renvoyés
        $resultat = [];
        foreach ($commandes as $cmd) {
            // Construction des lignes
            $items = [];
            foreach ($cmd->getItems() as $item) {
                $items[] = [
                    'nom' => $item->getNomProduit(),
                    'prixUnitaire' => $item->getPrixUnitaire(),
                    'quantite' => $item->getQuantite(),
                    'sousTotal' => $item->getSousTotal(),
                ];
            }

            $resultat[] = [
                'numero' => $cmd->getNumero(),
                'date' => $cmd->getCreatedAt()->format(\DateTimeInterface::ATOM),
                'statut' => $cmd->getStatut(),
                'sousTotal' => $cmd->getSousTotal(),
                'fraisLivraison' => $cmd->getFraisLivraison(),
                'total' => $cmd->getTotal(),
                'adresseLivraison' => $cmd->getAdresseLivraison(),
                'items' => $items,
            ];
        }

        return $this->json($resultat);
    }
}
