# Saveurs d'Occitanie — API Backend

API REST pour la boutique en ligne **Saveurs d'Occitanie**, projet pédagogique pour la certification **Développeur Web et Web Mobile (DWWM)**.

API REST sécurisée (JWT) qui expose la gestion des utilisateurs, du catalogue de produits et des commandes pour le frontend SPA `Saveurs d'Occitanie_FRONT`.

---

## Sommaire

1. [Stack technique](#stack-technique)
2. [Architecture du projet](#architecture-du-projet)
3. [Installation](#installation)
4. [Configuration](#configuration)
5. [Lancement](#lancement)
6. [Endpoints API](#endpoints-api)
7. [Sécurité](#sécurité)
8. [Modèle de données](#modèle-de-données)
9. [Tester l'API](#tester-lapi)
10. [Comptes de démonstration](#comptes-de-démonstration)
11. [Compétences DWWM couvertes](#compétences-dwwm-couvertes)

---

## Stack technique

| Catégorie | Technologie |
|---|---|
| Langage | PHP 8.4+ |
| Framework | Symfony 8.0 |
| API | API Platform 4.3 |
| ORM | Doctrine ORM 3.6 |
| Authentification | JWT (Lexik JWT Authentication Bundle 3.2) |
| Base de données | SQLite (par défaut) - migrable vers MySQL/PostgreSQL |
| CORS | Nelmio CORS Bundle |
| Anti brute-force | Symfony Rate Limiter |
| Validation | Symfony Validator |
| Fixtures | Doctrine Fixtures Bundle (dev) |

---

## Architecture du projet

```
Saveurs d'Occitanie_BACK/
│
├── bin/console                       # Console Symfony
├── compose.yaml                      # Docker Compose (optionnel)
├── composer.json                     # Dépendances PHP
│
├── config/
│   ├── bundles.php                   # Bundles Symfony enregistrés
│   ├── jwt/                          # Clés JWT (private.pem / public.pem)
│   ├── packages/
│   │   ├── api_platform.yaml         # Configuration API Platform
│   │   ├── doctrine.yaml             # Doctrine ORM
│   │   ├── lexik_jwt_authentication.yaml  # JWT
│   │   ├── nelmio_cors.yaml          # CORS
│   │   ├── rate_limiter.yaml         # Rate limiter (anti brute-force)
│   │   └── security.yaml             # Sécurité Symfony (firewalls, providers)
│   └── routes/
│       ├── api_auth.yaml             # Routes du AuthController
│       ├── api_platform.yaml         # Routes API Platform
│       └── lexik_jwt.yaml            # Route /api/login_check
│
├── migrations/
│   └── VersionXXXXXXXXXXXXXX.php     # Migrations Doctrine
│
├── src/
│   ├── Controller/Api/
│   │   ├── AuthController.php        # Inscription, profil, changement mdp
│   │   └── OrderController.php       # Commandes (checkout, historique)
│   │
│   ├── Entity/
│   │   ├── User.php                  # Utilisateur (client/admin)
│   │   ├── Product.php               # Produit du terroir
│   │   ├── Order.php                 # Commande (table customer_order)
│   │   └── OrderItem.php             # Ligne de commande
│   │
│   ├── Repository/
│   │   ├── UserRepository.php
│   │   ├── ProductRepository.php
│   │   ├── OrderRepository.php
│   │   └── OrderItemRepository.php
│   │
│   ├── Service/
│   │   └── InputSanitizer.php        # Sanitization des entrées utilisateur
│   │
│   ├── DataFixtures/
│   │   └── AppFixtures.php           # Données de démo (8 produits + 2 users)
│   │
│   └── Kernel.php
│
├── var/
│   ├── cache/                        # Cache Symfony
│   └── data.db                       # Base SQLite (générée)
│
└── vendor/                           # Dépendances composer (gitignored)
```

---

## Installation

### Prérequis

- **PHP >= 8.4** avec les extensions `ctype`, `iconv`, `pdo_sqlite` (ou `pdo_mysql`/`pdo_pgsql` selon la BDD choisie), `bcmath` (pour les calculs précis sur les prix)
- **Composer 2+**
- **OpenSSL** (pour générer les clés JWT)

### Étapes

```bash
# 1. Cloner le projet
git clone <url-du-repo> Saveurs_d_Occitanie_BACK
cd Saveurs_d_Occitanie_BACK

# 2. Installer les dépendances PHP
composer install

# 3. Copier le fichier .env.local et l'adapter (DB, CORS...)
cp .env .env.local
# Éditer .env.local si besoin (CORS_ALLOW_ORIGIN, DATABASE_URL...)

# 4. Générer les clés JWT (si pas déjà présentes dans config/jwt/)
php bin/console lexik:jwt:generate-keypair

# 5. Créer la base de données
php bin/console doctrine:database:create

# 6. Génerer les migrations
php bin/console make:migration

# 7. Appliquer les migrations
php bin/console doctrine:migrations:migrate

# 8. Charger les données de démo (8 produits + 2 utilisateurs)
php bin/console doctrine:fixtures:load
```

### En cas de modification d'entité

Quand tu modifies une entité ou en ajoutes une nouvelle :

```bash
# Générer une nouvelle migration à partir des entités modifiées
php bin/console make:migration

# Vérifier le SQL généré dans migrations/VersionXXXXXX.php

# L'appliquer
php bin/console doctrine:migrations:migrate
```

---

## Configuration

### Variables d'environnement (`.env.local`)

| Variable | Description | Exemple |
|---|---|---|
| `APP_ENV` | Environnement (dev / prod / test) | `dev` |
| `APP_SECRET` | Secret Symfony (à générer en prod) | (chaîne aléatoire) |
| `DATABASE_URL` | URL de connexion à la base | `sqlite:///%kernel.project_dir%/var/data.db` |
| `CORS_ALLOW_ORIGIN` | Domaines autorisés pour CORS (regex) | `^https?://(localhost\|127\.0\.0\.1)(:[0-9]+)?$` |
| `JWT_SECRET_KEY` | Chemin vers la clé privée JWT | `%kernel.project_dir%/config/jwt/private.pem` |
| `JWT_PUBLIC_KEY` | Chemin vers la clé publique JWT | `%kernel.project_dir%/config/jwt/public.pem` |
| `JWT_PASSPHRASE` | Passphrase de la clé privée | (chaîne aléatoire générée) |

### Configuration CORS pour brancher le front

Le front tourne par défaut sur `http://localhost:8000`. Pour autoriser d'autres origines :

```env
# Dans .env.local
CORS_ALLOW_ORIGIN='^https?://(localhost|127\.0\.0\.1|mon-domaine\.fr)(:[0-9]+)?$'
```

---

## Lancement

### En mode développement (Symfony CLI)

```bash
symfony server:start
# API accessible sur http://127.0.0.1:8000
```

### Sans Symfony CLI (PHP intégré)

```bash
php -S 127.0.0.1:8000 -t public/
```

### Avec Docker Compose

```bash
docker compose up -d
```

---

## Endpoints API

### Authentification

| Méthode | URL | Auth | Description |
|---|---|---|---|
| `POST` | `/api/register` | Public | Inscription d'un nouvel utilisateur |
| `POST` | `/api/login_check` | Public | Connexion (retourne un JWT) |
| `GET` | `/api/profile` | JWT | Profil de l'utilisateur connecté |
| `PUT` | `/api/profile` | JWT | Mise à jour du profil (firstname, lastname) |
| `POST` | `/api/profile/password` | JWT | Changement de mot de passe |

### Catalogue de produits (gérés via API Platform)

| Méthode | URL | Auth | Description |
|---|---|---|---|
| `GET` | `/api/products` | Public | Liste tous les produits |
| `GET` | `/api/products/{id}` | Public | Détail d'un produit |
| `POST` | `/api/products` | `ROLE_ADMIN` | Créer un produit |
| `PUT` | `/api/products/{id}` | `ROLE_ADMIN` | Modifier un produit |
| `DELETE` | `/api/products/{id}` | `ROLE_ADMIN` | Supprimer un produit |

### Commandes

| Méthode | URL | Auth | Description |
|---|---|---|---|
| `POST` | `/api/orders/checkout` | `ROLE_USER` | Créer une commande à partir d'un panier |
| `GET` | `/api/orders/mine` | `ROLE_USER` | Liste des commandes de l'utilisateur connecté |

### Documentation interactive (Swagger)

Une fois le serveur lancé : `http://127.0.0.1:8000/api` (UI Swagger fournie par API Platform)

---

## Sécurité

### Authentification JWT

L'API utilise des **JSON Web Tokens** signés en RS256 (clés RSA asymétriques).

**Workflow** :
1. L'utilisateur s'inscrit via `POST /api/register`
2. Il se connecte via `POST /api/login_check` et reçoit un JWT
3. Pour chaque requête protégée, le JWT est envoyé dans le header `Authorization: Bearer <token>`
4. Symfony vérifie la signature et l'expiration du token automatiquement

### Hashage des mots de passe

- Algorithme : **automatique** (par défaut argon2id si dispo, sinon bcrypt) via `password_hashers: 'auto'`
- Aucun mot de passe n'est jamais stocké en clair

### Validation de la complexité du mot de passe

Validée côté serveur via `Assert\Regex` dans `User.php` :
- Au moins 8 caractères
- 1 minuscule, 1 majuscule, 1 chiffre, 1 caractère spécial

Cette validation est doublée côté front (regex HTML5 sur l'input) — **principe de défense en profondeur**.

### Sanitization des entrées

Le service `InputSanitizer` (dans `src/Service/`) nettoie les entrées utilisateur :
- Suppression des balises HTML (`strip_tags`)
- Suppression des caractères de contrôle
- Trim et limitation de longueur

Appliqué dans tous les controllers AVANT les opérations sur la base.

### Protection CORS

Configurée via `nelmio_cors.yaml` + variable `CORS_ALLOW_ORIGIN`. Seuls les domaines explicitement autorisés peuvent appeler l'API.

### Rate limiting (anti brute-force)

Configuration prête dans `config/packages/rate_limiter.yaml` :
- **Login** : 5 tentatives par 15 minutes par IP
- **Register** : 3 tentatives par heure par IP

⚠️ Pour activer le throttling sur `/api/login_check`, ajouter dans `security.yaml` :

```yaml
firewalls:
    login:
        # ... config existante ...
        login_throttling:
            limiter: login_throttling
            max_attempts: 5
```

### Sécurité fine sur les commandes

L'entité `Order` utilise les expressions de sécurité d'API Platform :
```php
new Get(security: "is_granted('ROLE_USER') and object.getUser() == user")
```
 un utilisateur ne peut consulter que **ses propres** commandes.

---
## Table des attaques couvertes

| # | Attaque | Protection | Fichier(s) |
|---|---|---|---|
| 1 | **Injection SQL** | Doctrine ORM (paramètres liés) + Assert\Type | `src/Entity/*.php` |
| 2 | **XSS (stored)** | InputSanitizer (strip_tags) côté backend | `src/Service/InputSanitizer.php` |
| 3 | **XSS (reflected/DOM)** | sanitizeString() côté front + CSP | `script/script.js`, `index.html` |
| 4 | **Vol de session/cookies** | JWT Bearer (pas de cookie session) + TTL 1h | `config/packages/lexik_jwt_authentication.yaml` |
| 5 | **Paiement frauduleux** | Stripe Checkout + webhook signé HMAC | `src/Controller/Api/PaymentController.php` |
| 6 | **Brute-force login** | 5 tentatives / 15 min / IP | `config/packages/rate_limiter.yaml` |
| 7 | **Credential stuffing** | Idem brute-force + logs détection | `src/EventListener/LoginAttemptListener.php` |
| 8 | **Spam inscription** | 3 tentatives / 1 h / IP | `src/Controller/Api/AuthController.php` |
| 9 | **CSRF** | API stateless JWT (aucun cookie auto-envoyé) | `config/packages/security.yaml` |
| 10 | **Clickjacking** | X-Frame-Options DENY + CSP frame-ancestors | `src/EventListener/SecurityHeadersListener.php` |
| 11 | **MIME sniffing** | X-Content-Type-Options nosniff | Idem |
| 12 | **Mauvaise config serveur** | Headers OWASP + APP_ENV=prod cache les stacks | `src/EventListener/ApiExceptionListener.php` |
| 13 | **Upload malveillant** | SecureFileUploader (MIME check, getimagesize) | `src/Service/SecureFileUploader.php` |
| 14 | **DDoS** | Rate limit global 120/min + Cloudflare recommandé en prod | `src/EventListener/ApiRateLimiterListener.php` |
| 15 | **Énumération de comptes** | Messages d'erreur génériques sur /register | `src/Controller/Api/AuthController.php` |
| 16 | **Fuite de données (logs)** | Rotation 14/90/365 jours + format JSON | `config/packages/monolog.yaml` |
| 17 | **Man-in-the-middle (prod)** | HSTS 1 an | `src/EventListener/SecurityHeadersListener.php` |
| 18 | **Fuite de données (BDD)** | Bcrypt cost 13 pour mots de passe + email unique indexé | `src/Entity/User.php` |

---
# SDK Stripe
composer require stripe/stripe-php:^17.0

# Génération de la migration (pour stripeSessionId)
php bin/console make:migration
php bin/console doctrine:migrations:migrate

# Vider le cache
Remove-Item -Recurse -Force var\cache
---

---

## 🧪 Tester chaque protection

### 1. Brute-force login (rate limit)
```powershell
for ($i=1; $i -le 6; $i++) {
    curl -X POST http://localhost:8000/api/login_check `
        -H "Content-Type: application/json" `
        -d '{\"email\":\"client@test.fr\",\"password\":\"FAUX\"}'
}
```
→ À la 6e tentative : **429 Too Many Requests**

### 2. Brute-force register
```powershell
for ($i=1; $i -le 4; $i++) {
    curl -X POST http://localhost:8000/api/register `
        -H "Content-Type: application/json" `
        -d "{\"email\":\"spam$i@t.fr\",\"password\":\"Az1!aaaaa\",\"firstname\":\"X\",\"lastname\":\"Y\"}"
}
```
→ À la 4e : **429**

### 3. DDoS (rate limit global)
```powershell
# 130 requêtes rapides sur /api/products
for ($i=1; $i -le 130; $i++) {
    curl -s http://localhost:8000/api/products -o $null -w "%{http_code}`n"
}
```
→ Les 120 premières : **200 OK**, puis **429**

### 4. XSS stored (tentative injection)
```powershell
# Inscription avec payload XSS dans firstname
curl -X POST http://localhost:8000/api/register `
    -H "Content-Type: application/json" `
    -d '{\"email\":\"xss@t.fr\",\"password\":\"Az1!aaaaa\",\"firstname\":\"<script>alert(1)</script>\",\"lastname\":\"X\"}'
```
→ Inscription OK, mais le firstname est stocké SANS les balises script (strip_tags les supprime)

### 5. Complexité mot de passe
```powershell
curl -X POST http://localhost:8000/api/register `
    -H "Content-Type: application/json" `
    -d '{\"email\":\"weak@t.fr\",\"password\":\"azerty\",\"firstname\":\"X\",\"lastname\":\"Y\"}'
```
→ **400** avec message sur la complexité

### 6. Headers de sécurité
```powershell
curl -I http://localhost:8000/api/products
```
→ Doit contenir :
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Content-Security-Policy: default-src 'none'; ...`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy: geolocation=()...`
- `Cross-Origin-Resource-Policy: same-site`

### 7. Énumération de comptes
```powershell
# Email existant
curl -X POST http://localhost:8000/api/register `
    -H "Content-Type: application/json" `
    -d '{\"email\":\"client@test.fr\",\"password\":\"Az1!aaaaa\",\"firstname\":\"X\",\"lastname\":\"Y\"}'
```
→ Réponse : "Registration failed. Please verify your information." (générique, ne révèle PAS que l'email existe)

### 8. Webhook Stripe (signature)
```powershell
# Appel sans signature valide
curl -X POST http://localhost:8000/api/payment/webhook `
    -H "Content-Type: application/json" `
    -d '{"type":"checkout.session.completed"}'
```
→ **400** "Invalid signature" (la requête est rejetée car pas signée par Stripe)

---

## Points d'attention en production

### Avant la mise en prod

1. **Changer `APP_ENV=prod`** dans `.env.local`
2. **Clés Stripe LIVE** (pas de test) dans `.env.local` — et ne JAMAIS commit
3. **HTTPS obligatoire** (Let's Encrypt gratuit avec Certbot)
4. **Reverse proxy** (nginx/Cloudflare) → configurer `TRUSTED_PROXIES` dans `.env.local`
5. **Base de données** : mot de passe fort, pas d'accès distant, sauvegarde quotidienne
6. **APP_SECRET** : générer avec `openssl rand -hex 32` et mettre dans `.env.local`
7. **Permissions fichier** : `var/` writable par www-data, le reste read-only
8. **Désactiver l'accès à `/_profiler`** et `/_wdt` (déjà fait via APP_ENV=prod)

### Cloudflare recommandé en prod (anti-DDoS)

Symfony rate limiter protège de ~120 req/min/IP, mais face à un vrai DDoS distribué (milliers d'IP), il faut une couche en amont :
- **Cloudflare** (gratuit en plan basique) → filtre 80-90% des bots
- **Rate limiting Cloudflare** configurable par endpoint
- **Protection L7** (HTTP flood) active automatiquement

### Variables `.env.local` critiques

```env
APP_ENV=prod
APP_SECRET=<long-string-random-hex>
DATABASE_URL=mysql://user:STRONG_PASSWORD@prod-db:3306/dbname?charset=utf8mb4
CORS_ALLOW_ORIGIN=^https://(www\.)?saveurs-occitanie\.fr$
FRONT_URL=https://saveurs-occitanie.fr
STRIPE_SECRET_KEY=sk_live_XXXXX
STRIPE_PUBLIC_KEY=pk_live_XXXXX
STRIPE_WEBHOOK_SECRET=whsec_XXXXX
TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR
JWT_PASSPHRASE=<passphrase-des-clés-RSA>
```

### Sauvegarde base de données

```bash
# Script cron quotidien à 3h du matin, rétention 30 jours
mysqldump -u user -p dbname | gzip > /backup/db-$(date +%Y%m%d).sql.gz
find /backup -name "db-*.sql.gz" -mtime +30 -delete
```
---

Cette commande ajoute `stripe/stripe-php` aux dépendances dans `composer.json`.

## Configuration CSRF pour le webhook Stripe

Le webhook `/api/payment/webhook` est appelé par les serveurs Stripe (pas par le navigateur).
Il ne doit PAS être protégé par le firewall JWT. Pour ça, on ajoute une règle dans `security.yaml`
(déjà présente dans ma version livrée de `security.yaml`).

## Test du webhook en local avec Stripe CLI

```powershell
# Installer Stripe CLI : https://stripe.com/docs/stripe-cli
stripe login
stripe listen --forward-to localhost:8000/api/payment/webhook
```

La commande affiche un secret `whsec_...` à copier dans `.env.local` (STRIPE_WEBHOOK_SECRET).

Puis dans un autre terminal, déclencher un test :
```powershell
stripe trigger checkout.session.completed
```



## Modèle de données

### Diagramme simplifié

```
User                    Product
├── id (PK)             ├── id (PK)
├── email (UNIQUE)      ├── nom
├── password (hashé)    ├── categorie
├── roles               ├── libelleCategorie
├── firstname           ├── prix (decimal)
├── lastname            ├── image
└── createdAt           ├── description
                        ├── origine
                        ├── poids
                        ├── stock
                        └── createdAt
       │
       │ 1
       │
       ▼ N
Order                       OrderItem
├── id (PK)                 ├── id (PK)
├── numero (UNIQUE)         ├── commande_id (FK Order)
├── user_id (FK User)       ├── product_id (FK Product, nullable)
├── adresseLivraison        ├── nomProduit (snapshot)
├── sousTotal               ├── prixUnitaire (snapshot)
├── fraisLivraison          ├── quantite
├── total                   └── sousTotal
├── statut                          ▲
├── createdAt                       │
└── items ─────────────────────────┘ N
                                  1
```

### Pourquoi un snapshot dans `OrderItem` ?

Si le prix d'un produit change après la commande, le total ne doit pas changer rétroactivement. Si un produit est supprimé du catalogue, la commande historique reste consultable. C'est pourquoi `nomProduit` et `prixUnitaire` sont copiés dans `OrderItem` au moment de la commande, plutôt que d'être lus depuis `Product`.

---

## Tester l'API

### Avec curl

#### 1. Inscription

```bash
curl -X POST http://localhost:8000/api/register \
  -H "Content-Type: application/json" \
  -d '{
    "email": "test@test.fr",
    "password": "Test1234!",
    "firstname": "Jean",
    "lastname": "Test"
  }'
```

Test négatif (mot de passe trop faible) :
```bash
curl -X POST http://localhost:8000/api/register \
  -H "Content-Type: application/json" \
  -d '{"email":"x@x.fr","password":"azerty","firstname":"X","lastname":"Y"}'
# Réponse 400 : "Le mot de passe doit contenir au moins une majuscule..."
```

#### 2. Connexion

```bash
curl -X POST http://localhost:8000/api/login_check \
  -H "Content-Type: application/json" \
  -d '{"email": "client@test.fr", "password": "Client123!"}'
# Réponse : {"token": "eyJ0eXAiOiJKV1QiLCJh..."}
```

#### 3. Récupérer son profil (avec JWT)

```bash
TOKEN="eyJ0eXAiOiJKV1QiLCJh..."
curl http://localhost:8000/api/profile \
  -H "Authorization: Bearer $TOKEN"
```

#### 4. Lister les produits (public)

```bash
curl http://localhost:8000/api/products
```

#### 5. Créer une commande

```bash
curl -X POST http://localhost:8000/api/orders/checkout \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "adresseLivraison": "15 rue Test, 31000 Toulouse",
    "items": [
      {"productId": 1, "quantite": 2},
      {"productId": 3, "quantite": 1}
    ]
  }'
```

#### 6. Voir ses commandes

```bash
curl http://localhost:8000/api/orders/mine \
  -H "Authorization: Bearer $TOKEN"
```

### Avec Postman

Importe la collection en créant manuellement les requêtes ci-dessus, ou utilise l'UI Swagger sur `/api`.

---

## Comptes de démonstration

Créés automatiquement par les fixtures (`php bin/console doctrine:fixtures:load`) :

| Rôle | Email | Mot de passe |
|---|---|---|
| Client | `client@test.fr` | `Client123!` |
| Admin | `admin@test.fr` | `Admin123!` |

Le compte admin a accès aux opérations CRUD sur `/api/products`.

---

## Compétences DWWM couvertes

| Compétence | Implémentation |
|---|---|
| **Développer la partie back-end** | Controllers Symfony, services, repositories Doctrine |
| **Concevoir une base de données** | 4 entités liées (User, Product, Order, OrderItem) avec relations OneToMany / ManyToOne, contraintes d'unicité, index |
| **Mettre en place une base de données** | Migrations Doctrine, fixtures pour le peuplement initial |
| **Authentification sécurisée** | JWT signé en RS256, hash des mots de passe argon2id/bcrypt, validation de complexité côté serveur |
| **Sécurité des entrées utilisateur** | Service `InputSanitizer` (strip_tags, longueur, caractères de contrôle), validation Doctrine + Assert |
| **Architecture REST** | API Platform pour le CRUD produits, controllers custom pour la logique métier (commandes) |
| **Gestion des rôles** | `ROLE_USER`, `ROLE_ADMIN` avec contrôle d'accès dans security.yaml et expressions de sécurité API Platform |
| **Documentation API** | Swagger UI fourni par API Platform sur `/api` |
| **Configuration CORS** | Nelmio CORS Bundle, paramétrable par environnement |
| **Anti brute-force** | Symfony Rate Limiter configuré (5 tentatives login / 15 min) |
| **Versioning et déploiement** | composer.json verrouillé, migrations versionnées, .env.local pour l'environnement |

---

## Liens utiles

- **Frontend SPA** : voir le repo `Saveurs_d_Occitanie_FRONT`
- Documentation Symfony : https://symfony.com/doc
- Documentation API Platform : https://api-platform.com/docs/symfony
- Documentation Lexik JWT : https://github.com/lexik/LexikJWTAuthenticationBundle

## Références

- [OWASP Top 10 2021](https://owasp.org/Top10/)
- [OWASP Secure Headers](https://owasp.org/www-project-secure-headers/)
- [Symfony Security Best Practices](https://symfony.com/doc/current/security.html)
- [Stripe Webhook Signature](https://stripe.com/docs/webhooks/signatures)
- [CNIL RGPD - Durée de conservation des logs](https://www.cnil.fr/fr/securite-tracer-les-acces-et-gerer-les-incidents)

---
## Réinitialisation propre de la BDD si érreur suivre cette séquence 

- **1. Supprimer les anciennes migrations**               : Remove-Item migrations\Version*.php
- **2. Vider la base MySQL**                              : php bin/console doctrine:database:drop --force
- **3. Ré creer la base MySQL**                           : php bin/console doctrine:database:create
- **4. Générer une nouvelle migration unique pour MySQL** : php bin/console doctrine:migrations:diff
- **5. Appliquer la migration**                           : php bin/console doctrine:migrations:migrate --no-interaction
- **6. Charger les fixtures**                             : php bin/console doctrine:fixtures:load --no-interaction

- **Vérifier son environnement**   : php bin/console about


## création d'un docker

1. **docker compose down**
2. **docker compose up --build**


**Projet pédagogique - Avril 2026**
