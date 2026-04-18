<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\InputSanitizer;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Controller des endpoints d'authentification et de gestion du compte.
 *
 * Endpoints :
 *   - POST /api/register         : inscription publique (avec adresse optionnelle)
 *   - GET  /api/profile          : profil utilisateur (inclut l'adresse)
 *   - PUT  /api/profile          : mise à jour du profil (firstname, lastname, adresse)
 *   - POST /api/profile/password : changement de mot de passe
 */
#[Route('/api', name: 'api_')]
class AuthController extends AbstractController
{
    public function __construct(
        private ManagerRegistry $registry,
        private InputSanitizer $sanitizer
    ) {
    }

    #[Route('/register', name: 'register', methods: ['POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        ValidatorInterface $validator,
        UserRepository $userRepository
    ): JsonResponse {
        // Décodage du payload
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON payload.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Sanitization des champs
        $email = $this->sanitizer->sanitizeString((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $firstname = $this->sanitizer->sanitizeString((string) ($data['firstname'] ?? ''));
        $lastname = $this->sanitizer->sanitizeString((string) ($data['lastname'] ?? ''));
        // Adresse : optionnelle à l'inscription (longueur max 255)
        $adresse = isset($data['adresse'])
            ? $this->sanitizer->sanitizeString((string) $data['adresse'], 255)
            : null;

        // Vérification d'unicité
        if ($userRepository->findOneBy(['email' => $email])) {
            return $this->json(['error' => 'This email is already registered.'], JsonResponse::HTTP_CONFLICT);
        }

        // Création de l'entité avec le mot de passe EN CLAIR temporairement
        $user = new User();
        $user->setEmail($email);
        $user->setFirstname($firstname);
        $user->setLastname($lastname);
        $user->setPassword($password);
        $user->setRoles(['ROLE_USER']);
        // On enregistre l'adresse même si vide (le setter gère le null)
        if ($adresse !== null && $adresse !== '') {
            $user->setAdresse($adresse);
        }

        // Validation AVANT hash pour que la regex de complexité s'applique au vrai mot de passe
        $errors = $validator->validate($user);
        if (count($errors) > 0) {
            $messages = [];
            foreach ($errors as $error) {
                $messages[] = $error->getMessage();
            }
            return $this->json(['errors' => $messages], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Validation OK : on hash le mot de passe pour stockage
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
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Authentication required.'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        return $this->json([
            'email' => $user->getEmail(),
            'firstname' => $user->getFirstname(),
            'lastname' => $user->getLastname(),
            // Nouvelle propriété exposée dans la réponse
            // Renvoie null si pas d'adresse renseignée : côté front, le || '' gère ce cas
            'adresse' => $user->getAdresse(),
            'roles' => $user->getRoles(),
            'createdAt' => $user->getCreatedAt()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Mise à jour du profil utilisateur.
     * Champs modifiables : firstname, lastname, adresse
     * L'email n'est PAS modifiable (sert d'identifiant).
     */
    #[Route('/profile', name: 'profile_update', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function updateProfile(
        Request $request,
        ValidatorInterface $validator
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Authentication required.'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON payload.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Mise à jour conditionnelle des champs présents dans la requête
        if (isset($data['firstname'])) {
            $user->setFirstname($this->sanitizer->sanitizeString((string) $data['firstname']));
        }
        if (isset($data['lastname'])) {
            $user->setLastname($this->sanitizer->sanitizeString((string) $data['lastname']));
        }
        // Gestion de l'adresse :
        // array_key_exists au lieu de isset car on veut pouvoir recevoir explicitement null
        // pour effacer l'adresse (contrairement à "champ absent" qui signifie "ne pas toucher")
        if (array_key_exists('adresse', $data)) {
            $nouvelleAdresse = $data['adresse'];
            if ($nouvelleAdresse === null || $nouvelleAdresse === '') {
                // Effacement de l'adresse
                $user->setAdresse(null);
            } else {
                // Sanitization avec longueur max 255
                $user->setAdresse($this->sanitizer->sanitizeString((string) $nouvelleAdresse, 255));
            }
        }

        // Validation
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

    /**
     * Changement de mot de passe (avec vérification de l'ancien).
     */
    #[Route('/profile/password', name: 'profile_password', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function changePassword(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        ValidatorInterface $validator
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Authentication required.'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON payload.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $ancienMdp = (string) ($data['ancienMdp'] ?? '');
        $nouveauMdp = (string) ($data['nouveauMdp'] ?? '');

        // Vérification de l'ancien mot de passe
        if (!$passwordHasher->isPasswordValid($user, $ancienMdp)) {
            return $this->json(
                ['error' => 'Le mot de passe actuel est incorrect.'],
                JsonResponse::HTTP_UNAUTHORIZED
            );
        }

        // Application temporaire pour validation (regex de complexité)
        $user->setPassword($nouveauMdp);
        $errors = $validator->validate($user);
        if (count($errors) > 0) {
            $messages = [];
            foreach ($errors as $error) {
                $messages[] = $error->getMessage();
            }
            return $this->json(['errors' => $messages], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Hash du nouveau mot de passe
        $user->setPassword($passwordHasher->hashPassword($user, $nouveauMdp));
        $this->registry->getManager()->flush();

        return $this->json(['message' => 'Mot de passe modifié avec succès.']);
    }
}
