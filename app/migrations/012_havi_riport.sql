-- Havi riport: interaktív riportoldal titkos linkkel (belépés nélkül nyílik, mindig a friss adatokat mutatja).
-- Ügyfelenként és hónaponként egy érvényes link; „Új link” után a régi megszűnik (revoked_at).
-- A vezetői összefoglaló új mezője: a hónap fő témája (néhány szó), a riport „Fő téma” sorához.

CREATE TABLE report_links (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  month CHAR(4) NOT NULL,
  token CHAR(43) NOT NULL,
  created_at DATETIME NOT NULL,
  created_by INT UNSIGNED NULL,
  revoked_at DATETIME NULL,
  open_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_opened_at DATETIME NULL,
  UNIQUE KEY uq_report_token (token),
  KEY ix_report_month (client_id, month, revoked_at),
  CONSTRAINT fk_report_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_hungarian_ci;

ALTER TABLE month_reports ADD COLUMN topic VARCHAR(255) NOT NULL DEFAULT '' AFTER details;
