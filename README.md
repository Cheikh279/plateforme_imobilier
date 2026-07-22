# SECURSUUF — Plateforme immobilière intelligente

Plateforme web de **vente de terrains, vérification foncière et accompagnement administratif**.
Objectif : lutter contre la fraude foncière, les ventes multiples et les faux documents.

Stack : **PHP 8.2 + MySQL/MariaDB (XAMPP)** · **Tailwind CSS** · **Leaflet (cartes)** · **Chart.js** · **Lucide** (icônes).

---

## 🚀 Installation (XAMPP)

1. Démarrer **Apache** et **MySQL** dans le panneau de contrôle XAMPP.
2. Placer le dossier dans `C:\xampp\htdocs\plateforme_imobilier` (déjà fait).
3. **Créer la configuration** : copier le modèle et renseigner vos valeurs
   (base de données, `APP_KEY`, numéros Mobile Money) —
   ```
   cp config/config.sample.php config/config.php
   ```
   *(`config/config.php` n'est pas versionné : il contient vos secrets.)*
4. Ouvrir dans le navigateur : **http://localhost/plateforme_imobilier/install.php**
   → crée la base `plateforme_immobilier`, les tables et les données de démonstration.
4. Aller sur **http://localhost/plateforme_imobilier/**

> Astuce : par sécurité, supprimez `install.php` une fois l'installation faite.

---

## 🔑 Comptes de démonstration

Mot de passe commun : **`demo1234`**

| Rôle | Email |
|------|-------|
| Administrateur | admin@secursuuf.sn |
| Agent de vérification | agent@secursuuf.sn |
| Notaire | notaire@secursuuf.sn |
| Vendeur | vendeur@secursuuf.sn |
| Acheteur | acheteur@secursuuf.sn |

> ⚠️ Ces comptes ont un mot de passe public : ils sont réservés au **développement local**.

---

## 🔐 Mise en production (durcissement obligatoire)

Le projet est sécurisé pour un usage local. **Avant tout déploiement public**, effectuer ces 3 actions :

1. **Supprimer `install.php`** du serveur. Par sécurité, le fichier refuse déjà de s'exécuter
   ailleurs qu'en local (`127.0.0.1` / `::1`), mais il doit être retiré en production.
2. **Régénérer `APP_KEY`** dans `config/config.php` avec une valeur aléatoire unique :
   ```
   php -r "echo bin2hex(random_bytes(24));"
   ```
   *(à faire avant toute donnée chiffrée ; ne jamais réutiliser la clé de démo.)*
3. **Sécuriser MySQL** : créer un utilisateur dédié avec mot de passe fort (ne pas garder
   `root` sans mot de passe) et le renseigner dans `config/config.php`.

Penser aussi à : forcer **HTTPS**, changer les mots de passe des comptes de démonstration,
et renseigner les vrais numéros **Wave / Orange Money**.

---

## ✨ Fonctionnalités (cahier des charges)

- **5 rôles** : acheteur, vendeur, agent, notaire, administrateur — chacun avec son tableau de bord.
- **Vente de terrains** : annonces détaillées (galerie, documents, statut), validation admin avant publication.
- **Recherche & filtres** : mot-clé, région, prix, superficie, terrains vérifiés, tri.
- **Carte interactive** (Leaflet + OpenStreetMap) avec marqueurs par statut et popups.
- **Module « Faire vérifier mon terrain »** (module phare) :
  - formulaire multi-étapes (infos, terrain, documents),
  - création d'un **dossier à numéro unique** (ex : `VER-2026-000258`),
  - **analyse IA simulée** (score de complétude/cohérence),
  - **assignation automatique** d'un agent,
  - **paiement en 2 fois** (acompte 50 % + solde 50 %) via **Wave / Orange Money**, confirmé par l'admin,
  - **suivi en 5 étapes** + résultat 🟢🟡🟠🔴,
  - **rapport final signé électroniquement**.
- **Passeport numérique du terrain** : historique, ventes/mutations, documents, galerie, **QR code**.
- **Demander une visite** d'un terrain (l'acheteur planifie, le vendeur confirme/refuse).
- **Édition & suppression** d'annonce par le vendeur (ou l'admin).
- **Estimation IA dédiée** (`estimation.php`) : fourchette de prix + terrains comparables.
- **Profil & paramètres** (`profil.php`) : infos, changement de mot de passe, bascule 2FA.
- **Messagerie** acheteur ↔ vendeur : fils de conversation, réponses, notifications, compteur de non-lus.
- **Documents PDF réels** (via FPDF) : rapport de vérification (`rapport-pdf.php`) et reçu de paiement (`recu-pdf.php`).
- **Paiement** : Wave, Orange Money, Free Money, Visa, Mastercard (simulé).
- **Assistant IA** : chat de questions/réponses (documents, achat, mutation, estimation).
- **Pages** Contact & À propos, page **404** personnalisée, `.htaccess` (dossiers sensibles protégés).
- **Sécurité** : mots de passe hachés, jetons CSRF, sessions durcies, journal d'audit, garde de rôles.
- **UX** : responsive, mode clair/sombre, animations, statistiques animées.

---

## 📁 Structure

```
plateforme_imobilier/
├── config/         config.php, database.php (PDO)
├── includes/       header, footer, functions, land_card
├── dashboard/      index (routeur) + acheteur, vendeur, agent, notaire, admin
├── actions/        favori.php, contact.php
├── assets/         css, js, uploads
├── sql/            schema.sql
├── install.php     installateur en un clic
├── index.php  annonces.php  annonce.php  carte.php
├── verifier.php  suivi.php  passeport.php
├── publier.php  paiement.php  assistant.php
└── connexion.php  inscription.php  deconnexion.php
```

## 🛠️ Évolutions possibles

Backend NestJS/Laravel + PostgreSQL/PostGIS, vraie IA (OCR/OpenCV), passerelles de paiement réelles,
notifications SMS/WhatsApp, 2FA, application mobile (SaaS).
