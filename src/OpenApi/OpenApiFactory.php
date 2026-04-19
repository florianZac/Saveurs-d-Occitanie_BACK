<?php

namespace App\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

/**
 * Ajoute les endpoints CUSTOM (AuthController, OrderController, PaymentController)
 * à la documentation Swagger générée automatiquement par API Platform.
 *
 * Sans ce fichier, seuls les endpoints liés aux entités #[ApiResource] seraient documentés.
 */
#[AsDecorator('api_platform.openapi.factory')]
final readonly class OpenApiFactory implements OpenApiFactoryInterface
{
    public function __construct(
        private OpenApiFactoryInterface $decorated,
    ) {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decorated)($context);
        $paths = $openApi->getPaths();

        // ================================================================
        // AUTHENTIFICATION
        // ================================================================

        // POST /api/login_check
        $paths->addPath('/api/login_check', new PathItem(
            post: new Operation(
                operationId: 'apiLoginCheck',
                tags: ['Authentification'],
                summary: 'Connexion utilisateur (récupère un JWT)',
                description: 'Envoie email + password, reçoit un token JWT à utiliser dans Authorization: Bearer {token}',
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'application/json' => new MediaType(
                            schema: new \ArrayObject([
                                'type' => 'object',
                                'required' => ['email', 'password'],
                                'properties' => [
                                    'email' => ['type' => 'string', 'example' => 'client@test.fr'],
                                    'password' => ['type' => 'string', 'example' => 'Client123!'],
                                ],
                            ]),
                        ),
                    ]),
                ),
                responses: [
                    '200' => new Response(
                        description: 'Connexion réussie',
                        content: new \ArrayObject([
                            'application/json' => new MediaType(
                                schema: new \ArrayObject([
                                    'type' => 'object',
                                    'properties' => [
                                        'token' => ['type' => 'string', 'example' => 'eyJ0eXAiOiJKV1Q...'],
                                    ],
                                ]),
                            ),
                        ]),
                    ),
                    '401' => new Response(description: 'Identifiants invalides'),
                    '429' => new Response(description: 'Trop de tentatives (5 max / 15 min)'),
                ],
            ),
        ));

        // POST /api/register
        $paths->addPath('/api/register', new PathItem(
            post: new Operation(
                operationId: 'apiRegister',
                tags: ['Authentification'],
                summary: 'Inscription d\'un nouveau compte',
                description: 'Crée un nouveau compte client. Rate-limité à 3 inscriptions/heure/IP.',
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'application/json' => new MediaType(
                            schema: new \ArrayObject([
                                'type' => 'object',
                                'required' => ['email', 'password', 'firstname', 'lastname'],
                                'properties' => [
                                    'email' => ['type' => 'string', 'example' => 'nouveau@test.fr'],
                                    'password' => ['type' => 'string', 'example' => 'MotDePasse123!',
                                        'description' => '8+ caractères, 1 maj, 1 min, 1 chiffre, 1 spécial'],
                                    'firstname' => ['type' => 'string', 'example' => 'Jean'],
                                    'lastname' => ['type' => 'string', 'example' => 'Dupont'],
                                    'adresse' => ['type' => 'string', 'example' => '15 rue des Lilas, 31000 Toulouse',
                                        'description' => 'Optionnelle'],
                                ],
                            ]),
                        ),
                    ]),
                ),
                responses: [
                    '201' => new Response(description: 'Compte créé avec succès'),
                    '400' => new Response(description: 'Données invalides (mdp trop faible, etc.)'),
                    '409' => new Response(description: 'Email déjà utilisé'),
                    '429' => new Response(description: 'Trop d\'inscriptions (3 max / 1h / IP)'),
                ],
            ),
        ));

        // GET /api/profile
        $paths->addPath('/api/profile', new PathItem(
            get: new Operation(
                operationId: 'apiGetProfile',
                tags: ['Profil'],
                summary: 'Profil de l\'utilisateur connecté',
                description: 'Retourne email, firstname, lastname, adresse, roles, createdAt.',
                security: [['JWT' => []]],
                responses: [
                    '200' => new Response(
                        description: 'Profil utilisateur',
                        content: new \ArrayObject([
                            'application/json' => new MediaType(
                                schema: new \ArrayObject([
                                    'type' => 'object',
                                    'properties' => [
                                        'email' => ['type' => 'string'],
                                        'firstname' => ['type' => 'string'],
                                        'lastname' => ['type' => 'string'],
                                        'adresse' => ['type' => 'string', 'nullable' => true],
                                        'roles' => ['type' => 'array', 'items' => ['type' => 'string']],
                                        'createdAt' => ['type' => 'string'],
                                    ],
                                ]),
                            ),
                        ]),
                    ),
                    '401' => new Response(description: 'Non authentifié'),
                ],
            ),
            put: new Operation(
                operationId: 'apiUpdateProfile',
                tags: ['Profil'],
                summary: 'Mise à jour du profil',
                description: 'Modifie firstname, lastname, adresse. L\'email n\'est pas modifiable.',
                security: [['JWT' => []]],
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'application/json' => new MediaType(
                            schema: new \ArrayObject([
                                'type' => 'object',
                                'properties' => [
                                    'firstname' => ['type' => 'string', 'example' => 'Jean'],
                                    'lastname' => ['type' => 'string', 'example' => 'Dupont'],
                                    'adresse' => ['type' => 'string', 'example' => 'Nouvelle adresse',
                                        'description' => 'null ou "" pour effacer'],
                                ],
                            ]),
                        ),
                    ]),
                ),
                responses: [
                    '200' => new Response(description: 'Profil mis à jour'),
                    '401' => new Response(description: 'Non authentifié'),
                ],
            ),
        ));

        // POST /api/profile/password
        $paths->addPath('/api/profile/password', new PathItem(
            post: new Operation(
                operationId: 'apiChangePassword',
                tags: ['Profil'],
                summary: 'Changement de mot de passe',
                description: 'Requiert l\'ancien mot de passe pour validation. Le nouveau doit être différent et respecter la complexité.',
                security: [['JWT' => []]],
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'application/json' => new MediaType(
                            schema: new \ArrayObject([
                                'type' => 'object',
                                'required' => ['ancienMdp', 'nouveauMdp'],
                                'properties' => [
                                    'ancienMdp' => ['type' => 'string', 'example' => 'Client123!'],
                                    'nouveauMdp' => ['type' => 'string', 'example' => 'NouveauMdp123!'],
                                ],
                            ]),
                        ),
                    ]),
                ),
                responses: [
                    '200' => new Response(description: 'Mot de passe modifié'),
                    '400' => new Response(description: 'Nouveau mdp invalide ou identique à l\'ancien'),
                    '401' => new Response(description: 'Ancien mdp incorrect ou non authentifié'),
                ],
            ),
        ));

        // ================================================================
        // COMMANDES
        // ================================================================

        // POST /api/orders/checkout
        $paths->addPath('/api/orders/checkout', new PathItem(
            post: new Operation(
                operationId: 'apiCheckout',
                tags: ['Commandes'],
                summary: 'Créer une commande depuis un panier',
                description: 'Valide le stock, recalcule les prix côté serveur, crée la commande avec statut "en_attente".',
                security: [['JWT' => []]],
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'application/json' => new MediaType(
                            schema: new \ArrayObject([
                                'type' => 'object',
                                'required' => ['adresseLivraison', 'items'],
                                'properties' => [
                                    'adresseLivraison' => ['type' => 'string', 'example' => '15 rue des Lilas, 31000 Toulouse'],
                                    'items' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'productId' => ['type' => 'integer', 'example' => 1],
                                                'quantite' => ['type' => 'integer', 'example' => 2],
                                            ],
                                        ],
                                    ],
                                ],
                            ]),
                        ),
                    ]),
                ),
                responses: [
                    '201' => new Response(
                        description: 'Commande créée',
                        content: new \ArrayObject([
                            'application/json' => new MediaType(
                                schema: new \ArrayObject([
                                    'type' => 'object',
                                    'properties' => [
                                        'message' => ['type' => 'string'],
                                        'numero' => ['type' => 'string', 'example' => 'CMD-1713456789-1'],
                                        'sousTotal' => ['type' => 'string', 'example' => '25.00'],
                                        'fraisLivraison' => ['type' => 'string', 'example' => '5.00'],
                                        'total' => ['type' => 'string', 'example' => '30.00'],
                                        'statut' => ['type' => 'string', 'example' => 'en_attente'],
                                    ],
                                ]),
                            ),
                        ]),
                    ),
                    '400' => new Response(description: 'Panier vide ou données invalides'),
                    '401' => new Response(description: 'Non authentifié'),
                    '409' => new Response(description: 'Stock insuffisant'),
                ],
            ),
        ));

        // GET /api/orders/mine
        $paths->addPath('/api/orders/mine', new PathItem(
            get: new Operation(
                operationId: 'apiMyOrders',
                tags: ['Commandes'],
                summary: 'Historique des commandes de l\'utilisateur connecté',
                description: 'Liste toutes les commandes triées de la plus récente à la plus ancienne.',
                security: [['JWT' => []]],
                responses: [
                    '200' => new Response(
                        description: 'Liste des commandes',
                        content: new \ArrayObject([
                            'application/json' => new MediaType(
                                schema: new \ArrayObject([
                                    'type' => 'array',
                                    'items' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'numero' => ['type' => 'string'],
                                            'date' => ['type' => 'string'],
                                            'statut' => ['type' => 'string',
                                                'enum' => ['en_attente', 'payee', 'expediee', 'livree', 'annulee']],
                                            'sousTotal' => ['type' => 'string'],
                                            'fraisLivraison' => ['type' => 'string'],
                                            'total' => ['type' => 'string'],
                                            'adresseLivraison' => ['type' => 'string'],
                                            'items' => [
                                                'type' => 'array',
                                                'items' => [
                                                    'type' => 'object',
                                                    'properties' => [
                                                        'nom' => ['type' => 'string'],
                                                        'prixUnitaire' => ['type' => 'string'],
                                                        'quantite' => ['type' => 'integer'],
                                                        'sousTotal' => ['type' => 'string'],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ]),
                            ),
                        ]),
                    ),
                    '401' => new Response(description: 'Non authentifié'),
                ],
            ),
        ));

        // ================================================================
        // PAIEMENT STRIPE
        // ================================================================

        // POST /api/payment/create-session
        $paths->addPath('/api/payment/create-session', new PathItem(
            post: new Operation(
                operationId: 'apiCreatePaymentSession',
                tags: ['Paiement Stripe'],
                summary: 'Créer une session Stripe Checkout',
                description: 'Crée une session de paiement Stripe à partir d\'un numéro de commande. Retourne l\'URL Stripe.',
                security: [['JWT' => []]],
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'application/json' => new MediaType(
                            schema: new \ArrayObject([
                                'type' => 'object',
                                'required' => ['commandeNumero'],
                                'properties' => [
                                    'commandeNumero' => ['type' => 'string', 'example' => 'CMD-1713456789-1'],
                                ],
                            ]),
                        ),
                    ]),
                ),
                responses: [
                    '200' => new Response(
                        description: 'Session Stripe créée',
                        content: new \ArrayObject([
                            'application/json' => new MediaType(
                                schema: new \ArrayObject([
                                    'type' => 'object',
                                    'properties' => [
                                        'sessionId' => ['type' => 'string'],
                                        'url' => ['type' => 'string', 'description' => 'URL de redirection vers Stripe'],
                                    ],
                                ]),
                            ),
                        ]),
                    ),
                    '401' => new Response(description: 'Non authentifié'),
                    '403' => new Response(description: 'Commande appartenant à un autre utilisateur'),
                    '404' => new Response(description: 'Commande introuvable'),
                    '409' => new Response(description: 'Commande déjà traitée'),
                    '500' => new Response(description: 'Erreur Stripe'),
                ],
            ),
        ));

        // POST /api/payment/webhook
        $paths->addPath('/api/payment/webhook', new PathItem(
            post: new Operation(
                operationId: 'apiStripeWebhook',
                tags: ['Paiement Stripe'],
                summary: 'Webhook Stripe (appelé par Stripe)',
                description: 'Endpoint public appelé par les serveurs Stripe pour confirmer un paiement. Vérifie la signature HMAC.',
                responses: [
                    '200' => new Response(description: 'Événement traité'),
                    '400' => new Response(description: 'Signature invalide ou payload malformé'),
                ],
            ),
        ));

        // ================================================================
        // Schéma de sécurité JWT
        // ================================================================

        $schemas = $openApi->getComponents()->getSecuritySchemes() ?? new \ArrayObject();
        $schemas['JWT'] = new \ArrayObject([
            'type' => 'http',
            'scheme' => 'bearer',
            'bearerFormat' => 'JWT',
            'description' => 'Coller ici le token reçu depuis POST /api/login_check (sans "Bearer ", Swagger l\'ajoute)',
        ]);

        return $openApi;
    }
}
