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
 * Controller d'authentification et de gestion du compte utilisateur.
 *
 * Sécurité :
 *   - /register : rate-limité (3/h/IP) + validation stricte + anti-énumération
 *   - /profile : protégé par JWT (ROLE_USER)
 *   - /profile/password : vérification de l'ancien mdp + anti-réutilisation
 */
#[Route('/api', name: 'api_')]
class AuthController extends AbstractController
{
    public function __construct(
        private ManagerRegistry $registry,
        private InputSanitizer $sanitizer,
        // Injection du rate limiter register_attempt défini dans rate_limiter.yaml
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
        // --- Rate limit anti brute-force sur l'inscription ---
        // Empêche la création massive de comptes (spam, abus)
        $limiter = $this->registerAttemptLimiter->create($request->getClientIp() ?? 'anonymous');
        $limit = $limiter->consume(1);
        if (!$limit->isAccepted()) {
            return $this->json(
                ['error' => 'Trop de tentatives. Réessayez plus tard.'],
                JsonResponse::HTTP_TOO_MANY_REQUESTS,
                ['Retry-After' => $limit->getRetryAfter()->getTimestamp() - time()]
            );
        }

        // Décodage du payload
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON payload.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Sanitization des champs (pas sur le password : préserve les caractères spéciaux)
        $email = $this->sanitizer->sanitizeEmail((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $firstname = $this->sanitizer->sanitizeString((string) ($data['firstname'] ?? ''), 100);
        $lastname = $this->sanitizer->sanitizeString((string) ($data['lastname'] ?? ''), 100);
        $adresse = isset($data['adresse'])
            ? $this->sanitizer->sanitizeString((string) $data['adresse'], 255)
            : null;

        // --- Anti-énumération de comptes ---
        // Message générique pour ne pas révéler si un email est déjà enregistré
        // (empêche un attaquant de découvrir quels comptes existent)
        if ($userRepository->findOneBy(['email' => $email])) {
            return $this->json(
                ['error' => 'Registration failed. Please verify your information.'],
                JsonResponse::HTTP_CONFLICT
            );
        }

        // Création avec mot de passe en clair pour la validation Assert (regex)
        $user = new User();
        $user->setEmail($email);
        $user->setFirstname($firstname);
        $user->setLastname($lastname);
        $user->setPassword($password);
        $user->setRoles(['ROLE_USER']);
        if ($adresse !== null && $adresse !== '') {
            $user->setAdresse($adresse);
        }

        // Validation AVANT hash : la regex doit s'appliquer au vrai mot de passe
        $errors = $validator->validate($user);
        if (count($errors) > 0) {
            $messages = [];
            foreach ($errors as $error) {
                $messages[] = $error->getMessage();
            }
            return $this->json(['errors' => $messages], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Hash du mot de passe et persistance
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
            'adresse' => $user->getAdresse(),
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
        // array_key_exists pour distinguer "champ absent" et "champ null explicite"
        if (array_key_exists('adresse', $data)) {
            $nouvelleAdresse = $data['adresse'];
            if ($nouvelleAdresse === null || $nouvelleAdresse === '') {
                $user->setAdresse(null);
            } else {
                $user->setAdresse($this->sanitizer->sanitizeString((string) $nouvelleAdresse, 255));
            }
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

        // Vérif ancien mot de passe (protection contre changement non autorisé)
        if (!$passwordHasher->isPasswordValid($user, $ancienMdp)) {
            return $this->json(
                ['error' => 'Le mot de passe actuel est incorrect.'],
                JsonResponse::HTTP_UNAUTHORIZED
            );
        }

        // Anti-réutilisation du même mot de passe
        if ($ancienMdp === $nouveauMdp) {
            return $this->json(
                ['error' => 'Le nouveau mot de passe doit être différent de l\'ancien.'],
                JsonResponse::HTTP_BAD_REQUEST
            );
        }

        // Validation complexité regex avant hash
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
