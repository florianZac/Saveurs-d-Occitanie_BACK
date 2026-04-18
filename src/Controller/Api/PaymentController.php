<?php

namespace App\Controller\Api;

use App\Entity\Order;
use App\Repository\OrderRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Stripe;
use Stripe\Webhook;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Controller de paiement Stripe.
 *
 * Flux sécurisé :
 *   1. Front : appelle POST /api/payment/create-session avec un numéro de commande
 *   2. Back : crée une session Stripe Checkout (clés secrètes JAMAIS exposées au front)
 *   3. Front : redirige vers l'URL Stripe renvoyée
 *   4. Stripe : traite le paiement chez lui (pas de données CB sur notre serveur)
 *   5. Stripe : appelle le webhook /api/payment/webhook pour confirmation
 *   6. Back : vérifie la signature du webhook, met à jour la commande
 *
 * SÉCURITÉ CLÉ :
 *   - Les montants sont recalculés côté serveur depuis la commande
 *   - Le webhook vérifie la signature Stripe (HMAC) pour éviter les faux appels
 *   - Aucune donnée bancaire ne transite ni n'est stockée chez nous
 *   - Stripe gère la conformité PCI-DSS
 */
#[Route('/api/payment', name: 'api_payment_')]
class PaymentController extends AbstractController
{
    public function __construct(
        private ManagerRegistry $registry,
        private OrderRepository $orderRepository,
        private LoggerInterface $logger,
    ) {
        // Initialisation du SDK Stripe avec la clé secrète depuis .env.local
        // ⚠️ JAMAIS hardcoder cette clé, JAMAIS l'envoyer au front
        Stripe::setApiKey($_ENV['STRIPE_SECRET_KEY'] ?? '');
    }

    /**
     * Crée une session Stripe Checkout pour une commande existante.
     * Appelé par le front après la validation du panier (création de la commande).
     */
    #[Route('/create-session', name: 'create_session', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createSession(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['commandeNumero'])) {
            return $this->json(['error' => 'Numéro de commande requis.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Récupération de la commande depuis la BDD
        $commande = $this->orderRepository->findOneBy(['numero' => $data['commandeNumero']]);
        if (!$commande) {
            return $this->json(['error' => 'Commande introuvable.'], JsonResponse::HTTP_NOT_FOUND);
        }

        // --- VÉRIFICATION CRITIQUE ---
        // L'utilisateur ne peut payer QUE ses propres commandes
        if ($commande->getUser() !== $this->getUser()) {
            $this->logger->warning('Tentative paiement commande d\'un autre utilisateur', [
                'user' => $this->getUser()?->getUserIdentifier(),
                'commande' => $commande->getNumero(),
            ]);
            return $this->json(['error' => 'Accès refusé.'], JsonResponse::HTTP_FORBIDDEN);
        }

        // On n'autorise le paiement que si la commande est en attente
        if ($commande->getStatut() !== 'en_attente') {
            return $this->json(
                ['error' => 'Cette commande a déjà été traitée.'],
                JsonResponse::HTTP_CONFLICT
            );
        }

        // --- Construction des line_items depuis la commande ---
        // Les prix sont recalculés depuis la BDD, JAMAIS depuis le front
        // (principe : ne jamais faire confiance aux données envoyées par le client)
        $lineItems = [];
        foreach ($commande->getItems() as $item) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => [
                        'name' => $item->getNomProduit(),
                    ],
                    // Stripe attend les montants en centimes (integer)
                    'unit_amount' => (int) round((float) $item->getPrixUnitaire() * 100),
                ],
                'quantity' => $item->getQuantite(),
            ];
        }

        // Ajout des frais de livraison comme ligne séparée
        $fraisLivraison = (float) $commande->getFraisLivraison();
        if ($fraisLivraison > 0) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => ['name' => 'Frais de livraison'],
                    'unit_amount' => (int) round($fraisLivraison * 100),
                ],
                'quantity' => 1,
            ];
        }

        // URLs de retour (à ajuster selon ton front)
        $frontUrl = $_ENV['FRONT_URL'] ?? 'http://localhost:5500';

        try {
            // Création de la session Stripe
            $session = StripeSession::create([
                'payment_method_types' => ['card'],
                'line_items' => $lineItems,
                'mode' => 'payment',
                'success_url' => $frontUrl . '/compte?payment=success&numero=' . $commande->getNumero(),
                'cancel_url' => $frontUrl . '/panier?payment=cancelled',
                // Metadata pour retrouver la commande dans le webhook
                'metadata' => [
                    'commande_numero' => $commande->getNumero(),
                    'user_id' => $commande->getUser()->getId(),
                ],
                // Email pré-rempli pour accélérer le paiement
                'customer_email' => $commande->getUser()->getEmail(),
                // Expire la session au bout de 30 min pour éviter l'abandon indéfini
                'expires_at' => time() + 1800,
            ]);

            // Stockage de l'ID de session Stripe dans la commande (pour réconciliation)
            $commande->setStripeSessionId($session->id);
            $this->registry->getManager()->flush();

            return $this->json([
                'sessionId' => $session->id,
                'url' => $session->url,
            ]);

        } catch (\Exception $e) {
            // Log l'erreur côté serveur mais ne pas renvoyer le détail au client
            $this->logger->error('Stripe session creation failed', [
                'error' => $e->getMessage(),
                'commande' => $commande->getNumero(),
            ]);
            return $this->json(
                ['error' => 'Impossible de créer la session de paiement.'],
                JsonResponse::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Webhook Stripe : confirmation asynchrone du paiement.
     *
     * SÉCURITÉ : la signature du webhook est vérifiée avec le secret STRIPE_WEBHOOK_SECRET.
     * Sans cette vérification, n'importe qui pourrait appeler cet endpoint
     * en prétendant être Stripe pour valider de fausses commandes.
     *
     * Configuration :
     *   1. Dans le dashboard Stripe, créer un webhook pointant sur /api/payment/webhook
     *   2. Copier le "Signing secret" dans STRIPE_WEBHOOK_SECRET (.env.local)
     *   3. Événements à écouter : checkout.session.completed, checkout.session.expired
     */
    #[Route('/webhook', name: 'webhook', methods: ['POST'])]
    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = $request->headers->get('stripe-signature');
        $webhookSecret = $_ENV['STRIPE_WEBHOOK_SECRET'] ?? '';

        if (empty($webhookSecret)) {
            $this->logger->error('STRIPE_WEBHOOK_SECRET non configuré');
            return $this->json(['error' => 'Configuration error'], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }

        // --- VÉRIFICATION DE SIGNATURE (critique) ---
        // Stripe signe chaque webhook avec un HMAC-SHA256 de son secret.
        // Si la signature ne matche pas, la requête est rejetée.
        try {
            $event = Webhook::constructEvent($payload, $sigHeader, $webhookSecret);
        } catch (\UnexpectedValueException $e) {
            // Payload invalide
            $this->logger->warning('Stripe webhook: payload invalide', ['error' => $e->getMessage()]);
            return $this->json(['error' => 'Invalid payload'], JsonResponse::HTTP_BAD_REQUEST);
        } catch (SignatureVerificationException $e) {
            // Signature invalide : quelqu'un essaie de spoofer Stripe
            $this->logger->warning('Stripe webhook: signature invalide', [
                'ip' => $request->getClientIp(),
            ]);
            return $this->json(['error' => 'Invalid signature'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // --- Traitement de l'événement selon son type ---
        $manager = $this->registry->getManager();

        switch ($event->type) {
            case 'checkout.session.completed':
                $session = $event->data->object;
                $numero = $session->metadata->commande_numero ?? null;

                if ($numero) {
                    $commande = $this->orderRepository->findOneBy(['numero' => $numero]);
                    if ($commande && $commande->getStatut() === 'en_attente') {
                        $commande->setStatut('payee');
                        $manager->flush();
                        $this->logger->info('Commande payée', ['numero' => $numero]);
                    }
                }
                break;

            case 'checkout.session.expired':
                $session = $event->data->object;
                $numero = $session->metadata->commande_numero ?? null;

                if ($numero) {
                    $commande = $this->orderRepository->findOneBy(['numero' => $numero]);
                    if ($commande && $commande->getStatut() === 'en_attente') {
                        $commande->setStatut('annulee');
                        // TODO : remettre le stock en cas d'annulation
                        $manager->flush();
                    }
                }
                break;

            default:
                // Événement non géré : on log pour info mais on répond 200 OK
                // (sinon Stripe continue à retenter)
                $this->logger->info('Stripe webhook non géré', ['type' => $event->type]);
        }

        return $this->json(['received' => true]);
    }
}
