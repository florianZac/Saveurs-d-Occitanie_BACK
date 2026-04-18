<?php

namespace App\DataFixtures;

use App\Entity\Product;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Fixtures Doctrine : peuple la base avec des données de démo.
 *
 * Pour activer les fixtures :
 *   1. composer require --dev orm-fixtures
 *   2. php bin/console doctrine:fixtures:load
 *
 * Crée :
 *   - 8 produits du terroir (cohérents avec produits.js du front)
 *   - 2 utilisateurs : 1 client et 1 admin (avec adresse de démo)
 */
class AppFixtures extends Fixture
{
    public function __construct(private UserPasswordHasherInterface $passwordHasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        // -------------------------------------------------------
        // Création des utilisateurs de démonstration (avec adresse)
        // -------------------------------------------------------
        $client = new User();
        $client->setEmail('client@test.fr');
        $client->setFirstname('Jean');
        $client->setLastname('Martin');
        $client->setPassword($this->passwordHasher->hashPassword($client, 'Client123!'));
        $client->setRoles(['ROLE_USER']);
        // Adresse de démo pour pré-remplir la page compte
        $client->setAdresse('15 rue des Lilas, 31000 Toulouse');
        $manager->persist($client);

        $admin = new User();
        $admin->setEmail('admin@test.fr');
        $admin->setFirstname('Sophie');
        $admin->setLastname('Dupont');
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'Admin123!'));
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setAdresse('1 place du Capitole, 31000 Toulouse');
        $manager->persist($admin);

        // -------------------------------------------------------
        // Création des produits du terroir (cohérents avec produits.js)
        // -------------------------------------------------------
        $produits = [
            [
                'nom' => "Huile d'olive AOC de Nyons",
                'categorie' => 'epicerie',
                'libelleCategorie' => 'Épicerie fine',
                'prix' => '12.50',
                'image' => 'https://images.unsplash.com/photo-1474979266404-7eaacbcd87c5?w=600&q=80',
                'description' => "Huile d'olive extra-vierge AOC, pressée à froid dans un moulin traditionnel de la Drôme provençale.",
                'origine' => 'Nyons (Drôme)',
                'poids' => '500 ml',
                'stock' => 24,
            ],
            [
                'nom' => 'Miel de lavande IGP',
                'categorie' => 'epicerie',
                'libelleCategorie' => 'Épicerie fine',
                'prix' => '9.00',
                'image' => 'https://images.unsplash.com/photo-1587049352846-4a222e784d38?w=600&q=80',
                'description' => "Miel de lavande IGP Provence, récolté par un apiculteur du plateau de Valensole.",
                'origine' => 'Plateau de Valensole',
                'poids' => '250 g',
                'stock' => 40,
            ],
            [
                'nom' => 'Roquefort AOP affiné',
                'categorie' => 'fromage',
                'libelleCategorie' => 'Fromages',
                'prix' => '15.80',
                'image' => 'https://images.unsplash.com/photo-1452195100486-9cc805987862?w=600&q=80',
                'description' => "Roquefort AOP affiné 5 mois dans les caves naturelles du Combalou.",
                'origine' => 'Roquefort-sur-Soulzon',
                'poids' => '250 g',
                'stock' => 15,
            ],
            [
                'nom' => 'Tapenade noire artisanale',
                'categorie' => 'epicerie',
                'libelleCategorie' => 'Épicerie fine',
                'prix' => '6.20',
                'image' => 'https://images.unsplash.com/photo-1608897013039-887f21d8c804?w=600&q=80',
                'description' => "Tapenade d'olives noires préparée à la main, aux câpres et anchois.",
                'origine' => 'Provence',
                'poids' => '180 g',
                'stock' => 32,
            ],
            [
                'nom' => 'Cassoulet de Castelnaudary',
                'categorie' => 'epicerie',
                'libelleCategorie' => 'Épicerie fine',
                'prix' => '18.90',
                'image' => 'https://images.unsplash.com/photo-1543362906-acfc16c67564?w=600&q=80',
                'description' => "Cassoulet traditionnel aux haricots lingots, confit de canard et saucisse de Toulouse.",
                'origine' => 'Castelnaudary (Aude)',
                'poids' => '840 g',
                'stock' => 20,
            ],
            [
                'nom' => 'Nougat de Montélimar',
                'categorie' => 'confiserie',
                'libelleCategorie' => 'Confiseries',
                'prix' => '8.50',
                'image' => 'https://images.unsplash.com/photo-1582058091505-f87a2e55a40f?w=600&q=80',
                'description' => "Nougat blanc tendre aux amandes de Provence et miel de lavande.",
                'origine' => 'Montélimar',
                'poids' => '200 g',
                'stock' => 50,
            ],
            [
                'nom' => 'Confit de canard du Gers',
                'categorie' => 'epicerie',
                'libelleCategorie' => 'Épicerie fine',
                'prix' => '22.00',
                'image' => 'https://images.unsplash.com/photo-1532550907401-a500c9a57435?w=600&q=80',
                'description' => "4 cuisses de canard confites dans leur graisse, élevé en plein air dans le Gers.",
                'origine' => 'Gers',
                'poids' => '1.2 kg',
                'stock' => 12,
            ],
            [
                'nom' => 'Vin de Cahors AOC',
                'categorie' => 'vin',
                'libelleCategorie' => 'Vins & Spiritueux',
                'prix' => '14.00',
                'image' => 'https://images.unsplash.com/photo-1510812431401-41d2bd2722f3?w=600&q=80',
                'description' => "Vin rouge AOC Cahors 100% Malbec.",
                'origine' => 'Cahors (Lot)',
                'poids' => '75 cl',
                'stock' => 36,
            ],
        ];

        foreach ($produits as $data) {
            $p = new Product();
            $p->setNom($data['nom']);
            $p->setCategorie($data['categorie']);
            $p->setLibelleCategorie($data['libelleCategorie']);
            $p->setPrix($data['prix']);
            $p->setImage($data['image']);
            $p->setDescription($data['description']);
            $p->setOrigine($data['origine']);
            $p->setPoids($data['poids']);
            $p->setStock($data['stock']);
            $manager->persist($p);
        }

        $manager->flush();
    }
}
