<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\InputSanitizer;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Controller des endpoints d'authentification et de gestion du compte.
 *
 * Endpoints :
 *   - POST /api/register         : inscription publique (rate-limitée)
 *   - GET  /api/profile          : profil utilisateur connecté
 *   - PUT  /api/profile          : mise à jour du profil
 *   - POST /api/profile/password : changement de mot de passe
 *
 * La connexion (POST /api/login_check) est gérée par le firewall json_login
 * de Symfony avec login_throttling (rate-limiter via security.yaml).
 */
#[Route('/api', name: 'api_')]
class AuthController extends AbstractController
{
    public function __construct(
        private ManagerRegistry $registry,
        private InputSanitizer $sanitizer,
        // Injection du rate limiter "register_attempt"
        // Symfony génère automatiquement un service "{nom}Limiter" typé RateLimiterFactory
        #[Autowire(service: 'limiter.register_attempt')]
        private RateLimiterFactory $registerAttemptLimiter,
    ) {
    }

    #[Route('/register', name: 'register', methods: ['POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        ValidatorInterface $validator,
        UserRepository $userRepository
    ): JsonResponse {
        // --- Rate limit anti-bruteforce (3 inscriptions/heure/IP) ---
        $limiter = $this->registerAttemptLimiter->create($request->getClientIp() ?? 'anonymous');
        $limit = $limiter->consume(1);
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop de tentatives. Réessayez plus tard.'],
                JsonResponse::HTTP_TOO_MANY_REQUESTS,
                ['X-RateLimit-Retry-After' => $limit->getRetryAfter()->getTimestamp()]
            );
        }

        // --- Décodage et validation du payload ---
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON payload.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Sanitization (attention : PAS sur le mot de passe car cela modifierait les caractères spéciaux)
        $email = $this->sanitizer->sanitizeString((string) ($data['email'] ?? ''), 180);
        $password = (string) ($data['password'] ?? '');
        $firstname = $this->sanitizer->sanitizeString((string) ($data['firstname'] ?? ''), 100);
        $lastname = $this->sanitizer->sanitizeString((string) ($data['lastname'] ?? ''), 100);

        // --- Vérification d'unicité ---
        // Message générique pour éviter l'énumération des comptes existants (info leak)
        if ($userRepository->findOneBy(['email' => $email])) {
            return $this->json(
                ['error' => 'Registration failed. Please verify your information.'],
                JsonResponse::HTTP_CONFLICT
            );
        }

        // --- Création de l'entité avec le mot de passe EN CLAIR pour la validation ---
        $user = new User();
        $user->setEmail($email);
        $user->setFirstname($firstname);
        $user->setLastname($lastname);
        $user->setPassword($password);
        $user->setRoles(['ROLE_USER']);

        // Validation AVANT hash pour que la regex de complexité s'applique au vrai mot de passe
        $errors = $validator->validate($user);
        if (count($errors) > 0) {
            $messages = [];
            foreach ($errors as $error) {
                $messages[] = $error->getMessage();
            }
            return $this->json(['errors' => $messages], JsonResponse::HTTP_BAD_REQUEST);
        }

        // --- Hash et persistance ---
        $user->setPassword($passwordHasher->hashPassword($user, $password));

        $manager = $this->registry->getManager();
        $manager->persist($user);
        $manager->flush();

        return $this->json(
            ['message' => 'Registration successful. Please log in.'],
            JsonResponse::HTTP_CREATED
        );
    }

    #[Route('/profile', name: 'profile', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function profile(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->json([
            'email' => $user->getEmail(),
            'firstname' => $user->getFirstname(),
            'lastname' => $user->getLastname(),
            'roles' => $user->getRoles(),
            'createdAt' => $user->getCreatedAt()->format('Y-m-d H:i:s'),
        ]);
    }

    #[Route('/profile', name: 'profile_update', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function updateProfile(
        Request $request,
        ValidatorInterface $validator
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON payload.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        if (isset($data['firstname'])) {
            $user->setFirstname($this->sanitizer->sanitizeString((string) $data['firstname'], 100));
        }
        if (isset($data['lastname'])) {
            $user->setLastname($this->sanitizer->sanitizeString((string) $data['lastname'], 100));
        }

        $errors = $validator->validate($user);
        if (count($errors) > 0) {
            $messages = [];
            foreach ($errors as $error) {
                $messages[] = $error->getMessage();
            }
            return $this->json(['errors' => $messages], JsonResponse::HTTP_BAD_REQUEST);
        }

        $this->registry->getManager()->flush();

        return $this->json(['message' => 'Profile updated successfully.']);
    }

    #[Route('/profile/password', name: 'profile_password', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function changePassword(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        ValidatorInterface $validator
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON payload.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $ancienMdp = (string) ($data['ancienMdp'] ?? '');
        $nouveauMdp = (string) ($data['nouveauMdp'] ?? '');

        // Protection : empêche le changement de mdp sans connaître l'ancien
        if (!$passwordHasher->isPasswordValid($user, $ancienMdp)) {
            return $this->json(
                ['error' => 'Le mot de passe actuel est incorrect.'],
                JsonResponse::HTTP_UNAUTHORIZED
            );
        }

        // Protection : empêche de réutiliser le même mdp
        if ($ancienMdp === $nouveauMdp) {
            return $this->json(
                ['error' => 'Le nouveau mot de passe doit être différent de l\'ancien.'],
                JsonResponse::HTTP_BAD_REQUEST
            );
        }

        $user->setPassword($nouveauMdp);
        $errors = $validator->validate($user);
        if (count($errors) > 0) {
            $messages = [];
            foreach ($errors as $error) {
                $messages[] = $error->getMessage();
            }
            return $this->json(['errors' => $messages], JsonResponse::HTTP_BAD_REQUEST);
        }

        $user->setPassword($passwordHasher->hashPassword($user, $nouveauMdp));
        $this->registry->getManager()->flush();

        return $this->json(['message' => 'Mot de passe modifié avec succès.']);
    }
}
