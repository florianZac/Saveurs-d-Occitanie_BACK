<?php

namespace App\Service;

/**
 * Nettoie les entrées utilisateur pour éviter les injections et normaliser les données.
 *
 * ATTENTION : ce service ne remplace pas :
 *   - La validation (Assert dans les entités)
 *   - Le binding des paramètres Doctrine (qui protège contre l'injection SQL)
 *   - L'échappement en sortie (jamais faire confiance en sortie aussi)
 *
 * C'est une couche supplémentaire (défense en profondeur).
 */
class InputSanitizer
{
    /**
     * Nettoie une chaîne de caractères :
     *   - supprime les balises HTML/PHP (protège contre XSS stocké)
     *   - supprime les caractères de contrôle invisibles
     *   - normalise les espaces multiples en un seul
     *   - trim les espaces début/fin
     *   - tronque à une longueur maximale
     */
    public function sanitizeString(?string $value, int $maxLength = 255): string
    {
        $value = $value ?? '';
        // Supprime toutes les balises HTML et PHP
        $value = strip_tags($value);
        // Supprime les caractères de contrôle (null bytes, etc.) qui peuvent casser la BDD
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
        // Normalise les espaces (plusieurs espaces → un seul)
        $value = preg_replace('/\s+/u', ' ', $value);
        // Trim et tronque
        return mb_substr(trim($value), 0, $maxLength);
    }

    /**
     * Nettoyage spécifique pour les adresses email :
     *   - Passe en minuscules
     *   - Supprime les espaces
     *   - Tronque à la longueur max Doctrine (180)
     */
    public function sanitizeEmail(?string $value): string
    {
        $value = $this->sanitizeString($value, 180);
        return strtolower(str_replace(' ', '', $value));
    }

    /**
     * Nettoyage pour les champs numériques entiers :
     *   - Force la conversion en int (évite les injections via chaînes exotiques)
     *   - Optionnellement bornée par min/max
     */
    public function sanitizeInt(mixed $value, ?int $min = null, ?int $max = null): int
    {
        $value = (int) $value;
        if ($min !== null && $value < $min) {
            $value = $min;
        }
        if ($max !== null && $value > $max) {
            $value = $max;
        }
        return $value;
    }
}
