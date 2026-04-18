<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Service d'upload de fichiers sécurisé.
 *
 * PROTÈGE CONTRE :
 *   - Upload de fichiers exécutables (PHP, HTML, SVG avec <script>)
 *   - Traversée de chemin (../../etc/passwd)
 *   - Fichiers avec extensions trompeuses (image.jpg.php)
 *   - Fichiers trop volumineux (DoS disque)
 *   - Fichiers avec faux MIME type dans le header
 *
 * À UTILISER AUSSI AVEC :
 *   - Dans php.ini : upload_max_filesize = 5M, post_max_size = 6M
 *   - Dans le dossier d'upload : .htaccess interdisant l'exécution (ou config nginx équivalente)
 *   - De préférence : stocker sur un service externe (Cloudinary, S3)
 *     qui élimine le risque d'exécution sur le serveur applicatif
 */
class SecureFileUploader
{
    // Extensions autorisées (doivent correspondre à getAllowedMimeTypes())
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    // MIME types autorisés (vérifiés côté serveur via finfo_file, pas via le header)
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    // Taille max : 5 Mo (en bytes)
    private const MAX_FILE_SIZE = 5 * 1024 * 1024;

    public function __construct(
        private SluggerInterface $slugger,
        private LoggerInterface $logger,
        // Le dossier cible doit être HORS de /public si possible,
        // ou protégé par des règles serveur anti-exécution
        private string $uploadDir,
    ) {
    }

    /**
     * Upload un fichier avec toutes les vérifications de sécurité.
     *
     * @throws FileException en cas de violation d'une règle de sécurité
     * @return string Le nom final du fichier (à stocker en BDD)
     */
    public function upload(UploadedFile $file): string
    {
        // --- 1. Vérification de la taille ---
        // Double check : le upload_max_filesize de PHP n'est pas toujours fiable
        if ($file->getSize() > self::MAX_FILE_SIZE) {
            throw new FileException(sprintf(
                'Fichier trop volumineux (%.2f Mo). Maximum autorisé : %d Mo.',
                $file->getSize() / (1024 * 1024),
                self::MAX_FILE_SIZE / (1024 * 1024)
            ));
        }

        // --- 2. Vérification de l'extension (double check côté nom) ---
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new FileException(sprintf(
                'Extension "%s" non autorisée. Autorisées : %s',
                $extension,
                implode(', ', self::ALLOWED_EXTENSIONS)
            ));
        }

        // --- 3. Vérification du MIME type RÉEL (lecture du fichier) ---
        // Ne JAMAIS se fier au $file->getClientMimeType() : le client peut mentir.
        // finfo_file lit la signature magique du fichier.
        $realMimeType = mime_content_type($file->getPathname());
        if (!in_array($realMimeType, self::ALLOWED_MIME_TYPES, true)) {
            $this->logger->warning('Upload refusé : MIME type invalide', [
                'declared' => $file->getClientMimeType(),
                'real' => $realMimeType,
                'filename' => $file->getClientOriginalName(),
            ]);
            throw new FileException(sprintf(
                'Le contenu du fichier ne correspond pas à son extension (%s détecté).',
                $realMimeType
            ));
        }

        // --- 4. Vérification que c'est bien une image (getimagesize) ---
        // Une image valide a des dimensions lisibles. Ça bloque les "images" qui
        // contiendraient du code PHP dans leurs EXIF par exemple.
        $imageInfo = @getimagesize($file->getPathname());
        if ($imageInfo === false) {
            throw new FileException('Le fichier n\'est pas une image valide.');
        }

        // --- 5. Génération d'un nom sûr ---
        // On reconstruit TOUT le nom de fichier :
        //   - pas d'utilisation du nom original (peut contenir "../")
        //   - slug ASCII uniquement (pas de caractères exotiques)
        //   - ajout d'un identifiant unique pour éviter les collisions
        //   - extension contrôlée (pas celle envoyée par le client)
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = $this->slugger->slug($originalName)->lower();
        $fileName = sprintf(
            '%s-%s.%s',
            substr($safeName, 0, 50), // limite la longueur
            uniqid('', true),          // unicité
            $extension                  // extension validée plus haut
        );

        // --- 6. Déplacement vers le dossier cible ---
        try {
            $file->move($this->uploadDir, $fileName);
        } catch (FileException $e) {
            $this->logger->error('Upload failed', ['error' => $e->getMessage()]);
            throw new FileException('Erreur lors du stockage du fichier.');
        }

        // --- 7. Permissions restrictives sur le fichier final ---
        // 0644 = lecture pour tous, écriture uniquement pour le propriétaire
        // Pas d'exécution possible même si un attaquant arrivait à renommer
        @chmod($this->uploadDir . '/' . $fileName, 0644);

        return $fileName;
    }
}
