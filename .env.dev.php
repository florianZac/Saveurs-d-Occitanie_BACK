
###> symfony/framework-bundle ###
APP_SECRET=41e75df78addfa0fb243e0a9fceefb0c
###< symfony/framework-bundle ###

### Local development override for backend database and CORS
DATABASE_URL="mysql://florian:123456@localhost:3306/saveur_occitanie?serverVersion=8.0.44&charset=utf8mb4"
CORS_ALLOW_ORIGIN='^https?://(localhost|127\.0\.0\.1)(:[0-9]+)?$'

### URL du front (pour les redirections Stripe success/cancel)
FRONT_URL=http://localhost:5500

### Stripe - clés à récupérer depuis https://dashboard.stripe.com/test/apikeys
# ⚠️ Utiliser les clés TEST (sk_test_*, pk_test_*) en développement
# ⚠️ NE JAMAIS COMMIT ce fichier avec les vraies clés prod
STRIPE_SECRET_KEY=sk_test_REMPLACE_PAR_TA_CLE_SECRETE
STRIPE_PUBLIC_KEY=pk_test_REMPLACE_PAR_TA_CLE_PUBLIQUE

### Stripe Webhook - pour recevoir les confirmations de paiement
# Pour récupérer ce secret en dev, utiliser la CLI Stripe :
#   stripe login
#   stripe listen --forward-to localhost:8000/api/payment/webhook
# La commande affiche "Ready! Your webhook signing secret is whsec_XXXX"
STRIPE_WEBHOOK_SECRET=whsec_REMPLACE_PAR_LE_SECRET_DU_WEBHOOK