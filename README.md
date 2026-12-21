# Groupe Babia

Site web institutionnel de Groupe Babia Guinee, entreprise multisectorielle active
dans l'agroalimentaire, le BTP et le secteur minier en Guinee et en Afrique de
l'Ouest.

Le site bilingue utilise PHP et MySQL. Les pages HTML sont générées à partir
des modèles de `app/pages/`. Le formulaire, les actualités et l’espace privé
nécessitent les points d’entrée PHP.

## Vérification locale

Utiliser une version maintenue de PHP avec PDO MySQL, Fileinfo et les sessions.
Régénérer les pages après chaque modification des modèles.

```bash
node --check assets/js/main.js
php scripts/generate-fr-pages.php
php scripts/generate-en-pages.php
php build.php --with-admin
php scripts/verify-build.php
```

Si le service local du projet n’est pas déjà actif, lancer la prévisualisation
avec le routeur fourni, limité à la machine locale.

```bash
php -S 127.0.0.1:4173 scripts/local-router.php
```

## Livraison

Préparer le paquet complet dans `dist/`. Un push ne publie pas le site.
Vérifier la destination et la sauvegarde avant transfert. Préserver la
configuration de l’hébergement, les médias téléversés et la base de données.
Ne jamais committer les identifiants ou copies de production.

Après publication, contrôler les formulaires FR et EN jusqu’à l’espace privé
et à la boîte de réception. Une confirmation atteste l’enregistrement de la
demande. La réception effective du courriel doit être contrôlée séparément.

## Pages du site

- `index.html` : accueil avec hero slider 5 secondes.
- `groupe.html` : presentation institutionnelle.
- `agroalimentaire.html` : pole agroalimentaire et logique export.
- `btp.html` : pole Construction / BTP.
- `mines.html` : pole minier.
- `catalogue.html` : catalogue agroalimentaire avec filtres et selection devis.
- `contact.html` : contact et demande de devis.
- `mentions-legales.html` : informations legales de l'editeur.
- `confidentialite.html` : politique de confidentialite et traitement des demandes.

## Maintenance

- Plan de maintenance : `docs/livraison-maintenance/PLAN_MAINTENANCE.md`
- Livraison production : `docs/livraison-maintenance/LIVRAISON_PRODUCTION.md`
- Suivi incident : `docs/livraison-maintenance/SUIVI_INCIDENT.md`
- Rythme conseille : revue mensuelle des contenus, des coordonnees, des liens et
  des images ; publication immediate lorsqu'une disponibilite produit, un
  partenariat ou une annonce importante est confirmee par le client.
