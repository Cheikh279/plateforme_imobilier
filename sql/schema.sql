-- =====================================================================
--  TERAFI / PLATEFORME IMMOBILIERE INTELLIGENTE
--  Schema complet de la base de donnees (MySQL / MariaDB)
--  Genere pour XAMPP - MariaDB 10.4+
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS plateforme_immobilier
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE plateforme_immobilier;

-- ---------------------------------------------------------------------
--  UTILISATEURS (multi-roles)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS utilisateurs;
CREATE TABLE utilisateurs (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  nom           VARCHAR(100) NOT NULL,
  prenom        VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  telephone     VARCHAR(30),
  mot_de_passe  VARCHAR(255) NOT NULL,
  role          ENUM('acheteur','vendeur','agent','notaire','admin') NOT NULL DEFAULT 'acheteur',
  avatar        VARCHAR(255) DEFAULT NULL,
  ville         VARCHAR(100) DEFAULT NULL,
  bio           TEXT DEFAULT NULL,
  deux_fa       TINYINT(1) NOT NULL DEFAULT 0,
  actif         TINYINT(1) NOT NULL DEFAULT 1,
  cree_le       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  SITES (lotissements regroupant des parcelles)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS sites;
CREATE TABLE sites (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  reference    VARCHAR(30) NOT NULL UNIQUE,
  nom          VARCHAR(200) NOT NULL,
  description  TEXT,
  region       VARCHAR(100),
  departement  VARCHAR(100),
  commune      VARCHAR(100),
  quartier     VARCHAR(100),
  adresse      VARCHAR(255),
  latitude     DECIMAL(10,7),
  longitude    DECIMAL(10,7),
  image        VARCHAR(500),                          -- image / plan global du site
  video        VARCHAR(500),                          -- lien ou fichier video du site
  vendeur_id   INT,
  statut       ENUM('disponible','complet','bientot') NOT NULL DEFAULT 'disponible',
  mode         ENUM('parcelles','plan') NOT NULL DEFAULT 'parcelles',  -- parcelles individuelles OU plan interactif
  cree_le      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  DEMANDES DE PARCELLE SUR PLAN INTERACTIF (position X/Y en %)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS plan_demandes;
CREATE TABLE plan_demandes (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  site_id    INT NOT NULL,
  user_id    INT NULL,
  nom        VARCHAR(150),
  telephone  VARCHAR(30),
  x          DECIMAL(6,3) NOT NULL,                    -- position horizontale (% de l'image)
  y          DECIMAL(6,3) NOT NULL,                    -- position verticale (% de l'image)
  message    TEXT,                                     -- message du client
  numero_parcelle VARCHAR(50),                         -- n° de parcelle attribué par le vendeur
  prix       BIGINT,                                   -- prix communiqué par le vendeur
  superficie INT,                                      -- superficie communiquée
  reponse    TEXT,                                     -- réponse / infos du vendeur
  statut     ENUM('demande','reserve','vendu','refuse') NOT NULL DEFAULT 'demande',
  cree_le    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  TERRAINS (annonces / parcelles)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS terrains;
CREATE TABLE terrains (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  reference     VARCHAR(30) NOT NULL UNIQUE,
  titre         VARCHAR(200) NOT NULL,
  description   TEXT,
  prix          BIGINT NOT NULL,
  superficie    INT NOT NULL,                       -- en m2
  region        VARCHAR(100),
  departement   VARCHAR(100),
  commune       VARCHAR(100),
  quartier      VARCHAR(100),
  adresse       VARCHAR(255),
  latitude      DECIMAL(10,7),
  longitude     DECIMAL(10,7),
  type_document VARCHAR(100) NOT NULL DEFAULT 'titre_foncier',   -- liste OU saisie libre
  statut        ENUM('disponible','reserve','en_verification','vendu') NOT NULL DEFAULT 'disponible',
  valide        TINYINT(1) NOT NULL DEFAULT 0,       -- validation admin avant publication
  verifie       TINYINT(1) NOT NULL DEFAULT 0,       -- terrain verifie par un agent
  estimation_ia BIGINT DEFAULT NULL,                 -- estimation IA du prix
  vues          INT NOT NULL DEFAULT 0,
  vendeur_id    INT,
  site_id       INT NULL,                            -- parcelle rattachée à un site
  cree_le       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (vendeur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  MEDIAS (photos, video, drone, visite 360)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS medias;
CREATE TABLE medias (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  terrain_id  INT NOT NULL,
  url         VARCHAR(500) NOT NULL,
  type        ENUM('photo','video','drone','virtuelle') NOT NULL DEFAULT 'photo',
  principale  TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (terrain_id) REFERENCES terrains(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  DOCUMENTS (titre foncier, bail, deliberation, plan, permis)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS documents;
CREATE TABLE documents (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  terrain_id     INT DEFAULT NULL,
  verification_id INT DEFAULT NULL,
  type           ENUM('titre_foncier','bail','deliberation','plan_cadastral','permis','autre') DEFAULT 'autre',
  nom_fichier    VARCHAR(255) NOT NULL,
  url            VARCHAR(500) NOT NULL,
  statut         ENUM('en_attente','valide','rejete') DEFAULT 'en_attente',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  VERIFICATIONS (module phare : faire verifier un terrain)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS verifications;
CREATE TABLE verifications (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  reference         VARCHAR(30) NOT NULL UNIQUE,      -- ex: VER-2026-000258
  user_id           INT DEFAULT NULL,
  nom               VARCHAR(150) NOT NULL,
  telephone         VARCHAR(30),
  email             VARCHAR(150),
  localisation      VARCHAR(255),
  latitude          DECIMAL(10,7),
  longitude         DECIMAL(10,7),
  num_titre_foncier VARCHAR(100),
  num_bail          VARCHAR(100),
  num_lot           VARCHAR(100),
  num_parcelle      VARCHAR(100),
  commentaires      TEXT,
  etape             TINYINT NOT NULL DEFAULT 1,       -- 1..6
  statut            ENUM('nouveau','analyse','assigne','mission','administratif','termine','annule') NOT NULL DEFAULT 'nouveau',
  resultat          ENUM('en_cours','conforme','complement','incoherence','litige') NOT NULL DEFAULT 'en_cours',
  score_ia          INT DEFAULT NULL,                 -- score analyse documentaire (0-100)
  analyse_ia        TEXT DEFAULT NULL,                -- resume analyse IA
  agent_id          INT DEFAULT NULL,
  cree_le           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
  FOREIGN KEY (agent_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  RAPPORTS (rapport final agent / verification)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS rapports;
CREATE TABLE rapports (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  verification_id INT DEFAULT NULL,
  terrain_id      INT DEFAULT NULL,
  agent_id        INT DEFAULT NULL,
  contenu         TEXT,
  resultat        ENUM('conforme','complement','incoherence','litige') DEFAULT 'conforme',
  limites_ok      TINYINT(1) DEFAULT 1,
  gps_confirme    TINYINT(1) DEFAULT 1,
  signature       VARCHAR(150) DEFAULT NULL,          -- signature electronique
  signe_le        DATETIME DEFAULT NULL,
  envoye_le       DATETIME DEFAULT NULL,   -- date d'envoi du rapport au client
  cree_le         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (verification_id) REFERENCES verifications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  VENTES / TRANSACTIONS
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS ventes;
CREATE TABLE ventes (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  reference    VARCHAR(30) NOT NULL UNIQUE,
  terrain_id   INT NOT NULL,
  acheteur_id  INT,
  vendeur_id   INT,
  notaire_id   INT DEFAULT NULL,
  prix         BIGINT NOT NULL,
  acompte      BIGINT DEFAULT 0,
  statut       ENUM('reservation','acompte_paye','en_mutation','finalisee','annulee') DEFAULT 'reservation',
  cree_le      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (terrain_id) REFERENCES terrains(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  PAIEMENTS
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS paiements;
CREATE TABLE paiements (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  reference    VARCHAR(40) NOT NULL UNIQUE,
  user_id      INT,
  vente_id     INT DEFAULT NULL,
  verification_id INT DEFAULT NULL,
  montant      BIGINT NOT NULL,
  methode      ENUM('wave','orange_money','free_money','visa','mastercard') NOT NULL,
  statut       ENUM('en_attente','reussi','echoue','rembourse') DEFAULT 'reussi',
  objet        VARCHAR(200),
  cree_le      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  FAVORIS
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS favoris;
CREATE TABLE favoris (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  terrain_id INT NOT NULL,
  cree_le    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_fav (user_id, terrain_id),
  FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  FOREIGN KEY (terrain_id) REFERENCES terrains(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  MESSAGES (contact vendeur)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS messages;
CREATE TABLE messages (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  terrain_id    INT DEFAULT NULL,
  expediteur_id INT DEFAULT NULL,
  destinataire_id INT DEFAULT NULL,
  nom           VARCHAR(150),
  email         VARCHAR(150),
  contenu       TEXT NOT NULL,
  lu            TINYINT(1) DEFAULT 0,
  cree_le       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  VISITES (demandes de visite d'un terrain)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS visites;
CREATE TABLE visites (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  terrain_id     INT NOT NULL,
  user_id        INT DEFAULT NULL,
  nom            VARCHAR(150),
  telephone      VARCHAR(30),
  date_souhaitee DATE DEFAULT NULL,
  message        TEXT,
  statut         ENUM('demandee','confirmee','annulee','effectuee') DEFAULT 'demandee',
  cree_le        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (terrain_id) REFERENCES terrains(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  NOTIFICATIONS
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS notifications;
CREATE TABLE notifications (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  user_id  INT NOT NULL,
  titre    VARCHAR(200) NOT NULL,
  message  VARCHAR(500),
  type     ENUM('info','succes','alerte','paiement','verification') DEFAULT 'info',
  lien     VARCHAR(255) DEFAULT NULL,
  lu       TINYINT(1) DEFAULT 0,
  cree_le  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  HISTORIQUE / PASSEPORT NUMERIQUE DU TERRAIN
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS historique;
CREATE TABLE historique (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  terrain_id  INT NOT NULL,
  action      VARCHAR(150) NOT NULL,
  description VARCHAR(500),
  icone       VARCHAR(50) DEFAULT 'circle',
  cree_le     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (terrain_id) REFERENCES terrains(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  JOURNAL D'AUDIT (securite)
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS audit_log;
CREATE TABLE audit_log (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  user_id  INT DEFAULT NULL,
  action   VARCHAR(150),
  details  VARCHAR(500),
  ip       VARCHAR(45),
  cree_le  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  INDEX (montee en charge / performance)
-- ---------------------------------------------------------------------
ALTER TABLE terrains      ADD INDEX idx_valide_statut (valide, statut);
ALTER TABLE terrains      ADD INDEX idx_region (region);
ALTER TABLE terrains      ADD INDEX idx_cree (cree_le);
ALTER TABLE terrains      ADD INDEX idx_prix (prix);
ALTER TABLE medias        ADD INDEX idx_terrain_princ (terrain_id, principale);
ALTER TABLE verifications ADD INDEX idx_statut (statut);
ALTER TABLE verifications ADD INDEX idx_resultat (resultat);
ALTER TABLE notifications ADD INDEX idx_user_lu (user_id, lu);
ALTER TABLE messages      ADD INDEX idx_dest_lu (destinataire_id, lu);
ALTER TABLE utilisateurs  ADD INDEX idx_role_actif (role, actif);
ALTER TABLE audit_log     ADD INDEX idx_cree (cree_le);
ALTER TABLE plan_demandes ADD INDEX idx_statut (statut);
-- Parcelles d'un site : point chaud sur les grands lotissements (10 000+ lots)
ALTER TABLE terrains      ADD INDEX idx_site_statut (site_id, statut);
-- Couvrant : parcelles d'un site triees par statut puis prix, sans filesort
ALTER TABLE terrains      ADD INDEX idx_site_statut_prix (site_id, statut, prix);
ALTER TABLE terrains      ADD INDEX idx_valide_statut_cree (valide, statut, cree_le);
ALTER TABLE terrains      ADD INDEX idx_valide_cree (valide, cree_le);
ALTER TABLE terrains      ADD INDEX idx_commune (commune);
ALTER TABLE terrains      ADD INDEX idx_superficie (superficie);
ALTER TABLE documents     ADD INDEX idx_verif (verification_id);
ALTER TABLE documents     ADD INDEX idx_doc_terrain (terrain_id);
ALTER TABLE visites       ADD INDEX idx_visite_terrain (terrain_id);
ALTER TABLE visites       ADD INDEX idx_visite_user (user_id);
ALTER TABLE ventes        ADD INDEX idx_vente_acheteur (acheteur_id);
ALTER TABLE ventes        ADD INDEX idx_vente_vendeur (vendeur_id);
ALTER TABLE messages      ADD INDEX idx_msg_thread (terrain_id, destinataire_id, expediteur_id);
ALTER TABLE messages      ADD INDEX idx_msg_exp (expediteur_id);
ALTER TABLE historique    ADD INDEX idx_hist_terrain (terrain_id, cree_le);
ALTER TABLE plan_demandes ADD INDEX idx_plan_site_st (site_id, statut);

SET FOREIGN_KEY_CHECKS = 1;
