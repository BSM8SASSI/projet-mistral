-- =============================================================
--  Base de données du Portail Réseau Mistral
--  1) Exécuter ce fichier (phpMyAdmin → Importer, ou : mysql -u root < import.sql)
--  2) Puis lancer sql/import_gtfs.php pour remplir les tables avec le GTFS
-- =============================================================

CREATE DATABASE IF NOT EXISTS mistral
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mistral;

-- On supprime dans l'ordre inverse des dépendances (clés étrangères)
DROP TABLE IF EXISTS tentatives_connexion;
DROP TABLE IF EXISTS favoris;
DROP TABLE IF EXISTS utilisateurs;
DROP TABLE IF EXISTS traces;
DROP TABLE IF EXISTS ligne_arret;
DROP TABLE IF EXISTS horaires;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS calendrier_dates;
DROP TABLE IF EXISTS calendrier;
DROP TABLE IF EXISTS arrets;
DROP TABLE IF EXISTS lignes;

-- Lignes de bus (GTFS : routes.txt)
CREATE TABLE lignes (
  id       VARCHAR(50)  PRIMARY KEY,      -- route_id
  numero   VARCHAR(20)  NOT NULL,         -- route_short_name (ex. "1", "U")
  nom      VARCHAR(255) NOT NULL,         -- route_long_name
  couleur  CHAR(7)      NOT NULL DEFAULT '#888888'  -- route_color avec le #
) ENGINE=InnoDB;

-- Arrêts (GTFS : stops.txt)
CREATE TABLE arrets (
  id   VARCHAR(50)  PRIMARY KEY,          -- stop_id
  nom  VARCHAR(255) NOT NULL,             -- stop_name
  lat  DECIMAL(9,6),                      -- stop_lat
  lon  DECIMAL(9,6),                      -- stop_lon
  INDEX idx_arrets_nom (nom)
) ENGINE=InnoDB;

-- Jours de circulation (GTFS : calendar.txt)
CREATE TABLE calendrier (
  service_id  VARCHAR(100) PRIMARY KEY,
  lundi TINYINT NOT NULL, mardi TINYINT NOT NULL, mercredi TINYINT NOT NULL,
  jeudi TINYINT NOT NULL, vendredi TINYINT NOT NULL, samedi TINYINT NOT NULL,
  dimanche TINYINT NOT NULL,
  date_debut DATE NOT NULL,
  date_fin   DATE NOT NULL
) ENGINE=InnoDB;

-- Exceptions au calendrier (GTFS : calendar_dates.txt) : 1 = ajouté ce jour, 2 = supprimé ce jour
CREATE TABLE calendrier_dates (
  service_id VARCHAR(100) NOT NULL,
  date       DATE NOT NULL,
  type       TINYINT NOT NULL,
  PRIMARY KEY (service_id, date)
) ENGINE=InnoDB;

-- Courses = un passage précis d'un bus sur une ligne (GTFS : trips.txt)
CREATE TABLE courses (
  id          VARCHAR(100) PRIMARY KEY,   -- trip_id
  ligne_id    VARCHAR(50)  NOT NULL,      -- route_id
  service_id  VARCHAR(100) NOT NULL,      -- lien vers calendrier
  direction   VARCHAR(255),               -- trip_headsign
  sens        TINYINT NOT NULL DEFAULT 0, -- direction_id (0 ou 1)
  FOREIGN KEY (ligne_id) REFERENCES lignes(id) ON DELETE CASCADE,
  INDEX idx_courses_service (service_id)
) ENGINE=InnoDB;

-- Horaires de passage de chaque course à chaque arrêt (GTFS : stop_times.txt)
-- TIME accepte les heures > 24 (ex. 25:10:00 = 1h10 du matin, après minuit)
CREATE TABLE horaires (
  course_id     VARCHAR(100) NOT NULL,
  arret_id      VARCHAR(50)  NOT NULL,
  heure_arrivee TIME NOT NULL,
  heure_depart  TIME NOT NULL,
  ordre         INT  NOT NULL,            -- stop_sequence
  PRIMARY KEY (course_id, ordre),
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (arret_id)  REFERENCES arrets(id)  ON DELETE CASCADE,
  INDEX idx_horaires_arret_heure (arret_id, heure_depart)
) ENGINE=InnoDB;

-- Table de liaison : quels arrêts sont desservis par quelle ligne, dans quel ordre
-- (calculée à l'import à partir de la course la plus longue de chaque sens)
CREATE TABLE ligne_arret (
  ligne_id VARCHAR(50) NOT NULL,
  sens     TINYINT     NOT NULL,
  ordre    INT         NOT NULL,
  arret_id VARCHAR(50) NOT NULL,
  PRIMARY KEY (ligne_id, sens, ordre),
  FOREIGN KEY (ligne_id) REFERENCES lignes(id) ON DELETE CASCADE,
  FOREIGN KEY (arret_id) REFERENCES arrets(id) ON DELETE CASCADE,
  INDEX idx_ligne_arret_arret (arret_id)
) ENGINE=InnoDB;

-- Tracé réel de chaque ligne dans les rues (GTFS : shapes.txt), par sens
-- Une ligne = un point GPS du parcours, dans l'ordre (calculé à l'import)
CREATE TABLE traces (
  ligne_id VARCHAR(50) NOT NULL,
  sens     TINYINT     NOT NULL,
  ordre    INT         NOT NULL,
  lat      DECIMAL(9,6) NOT NULL,
  lon      DECIMAL(9,6) NOT NULL,
  PRIMARY KEY (ligne_id, sens, ordre),
  FOREIGN KEY (ligne_id) REFERENCES lignes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Comptes utilisateurs
CREATE TABLE utilisateurs (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  pseudo       VARCHAR(30)  NOT NULL UNIQUE,
  mot_de_passe VARCHAR(255) NOT NULL,     -- HACHÉ avec password_hash(), jamais en clair
  role         VARCHAR(20)  NOT NULL DEFAULT 'utilisateur',  -- 'utilisateur' ou 'admin'
  cree_le      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Favoris (réservés aux utilisateurs connectés)
CREATE TABLE favoris (
  utilisateur_id INT         NOT NULL,
  arret_id       VARCHAR(50) NOT NULL,
  ajoute_le      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (utilisateur_id, arret_id),
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  FOREIGN KEY (arret_id)       REFERENCES arrets(id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- Tentatives de connexion RATÉES (protection contre les essais de mots de passe en série)
-- Après 5 échecs en 15 minutes pour un même pseudo, la connexion est bloquée (code 429).
CREATE TABLE tentatives_connexion (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  pseudo    VARCHAR(30) NOT NULL,
  ip        VARCHAR(45) NOT NULL,
  essaye_le DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tentatives_pseudo_date (pseudo, essaye_le)
) ENGINE=InnoDB;
