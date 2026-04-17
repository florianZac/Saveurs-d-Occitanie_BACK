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
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api', name: 'api_')]
class AuthController extends AbstractController
{
    public function __construct(private ManagerRegistry $registry, private InputSanitizer $sanitizer)
    {
    }

    #[Route('/register', name: 'register', methods: ['POST'])]
    public function register(Request $request, UserPasswordHasherInterface $passwordHasher, ValidatorInterface $validator, UserRepository $userRepository): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!is_array($data)) {
            return $this->json(['error' => 'Invalid JSON payload.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $email = $this->sanitizer->sanitizeString((string) ($data['email'] ?? ''));
        $password = $this->sanitizer->sanitizeString((string) ($data['password'] ?? ''));
        $firstname = $this->sanitizer->sanitizeString((string) ($data['firstname'] ?? ''));
        $lastname = $this->sanitizer->sanitizeString((string) ($data['lastname'] ?? ''));

        if ($userRepository->findOneBy(['email' => $email])) {
            return $this->json(['error' => 'This email is already registered.'], JsonResponse::HTTP_CONFLICT);
        }

        $user = new User();
        $user->setEmail($email);
        $user->setFirstname($firstname);
        $user->setLastname($lastname);
        $user->setPassword($passwordHasher->hashPassword($user, $password));
        $user->setRoles(['ROLE_USER']);

        $errors = $validator->validate($user);
        if (count($errors) > 0) {
            $message = [];
            foreach ($errors as $error) {
                $message[] = $error->getMessage();
            }

            return $this->json(['errors' => $message], JsonResponse::HTTP_BAD_REQUEST);
        }

        $manager = $this->registry->getManager();
        $manager->persist($user);
        $manager->flush();

        return $this->json(['message' => 'Registration successful. Please log in.'], JsonResponse::HTTP_CREATED);
    }

    #[Route('/profile', name: 'profile', methods: ['GET'])]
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
            'roles' => $user->getRoles(),
            'createdAt' => $user->getCreatedAt()->format('Y-m-d H:i:s'),
        ]);
    }
}
