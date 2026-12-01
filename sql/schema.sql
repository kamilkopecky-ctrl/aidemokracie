-- AI a demokracie – databáze (MySQL / MariaDB)
CREATE TABLE IF NOT EXISTS visits_daily (day DATE PRIMARY KEY, hits INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS visit_seen (hash CHAR(64) PRIMARY KEY, day DATE NOT NULL, KEY (day)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- kandidáti na nové případy: sbírá cron/collect.php, třídí cron/classify.php, schvaluje redaktor v admin/
CREATE TABLE IF NOT EXISTS candidates (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  url_hash    CHAR(64) NOT NULL UNIQUE,
  url         TEXT NOT NULL,
  title       VARCHAR(600) NOT NULL,
  source      VARCHAR(200) NULL,
  published   DATETIME NULL,
  query       VARCHAR(200) NULL,
  lang        VARCHAR(10) NULL,
  status      ENUM('new','candidate','rejected_ai','rejected','published') NOT NULL DEFAULT 'new',
  ai_json     MEDIUMTEXT NULL,
  case_id     VARCHAR(60) NULL,
  fetched_at  DATETIME NOT NULL,
  reviewed_at DATETIME NULL,
  KEY (status, fetched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
