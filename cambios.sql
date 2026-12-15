-- 2026-11-24 · Adjuntos al pasar una quote a orden
-- Correr en MySQL de IONOS y TAMBIÉN en la base local de Laragon (o usar `php spark migrate` en su lugar).
-- Si la tabla o la columna ya existen, MySQL da error "already exists / Duplicate column": significa que ya estaba, no pasa nada.

CREATE TABLE IF NOT EXISTS quote_files (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    quote_id    INT UNSIGNED NOT NULL,
    name        VARCHAR(200) NOT NULL,
    stored_name VARCHAR(80)  NOT NULL,
    mime        VARCHAR(120) NOT NULL,
    size        INT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_by INT UNSIGNED NULL,
    created_at  DATETIME NULL,
    PRIMARY KEY (id),
    KEY quote_id (quote_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE quotes ADD COLUMN via_api TINYINT(1) NOT NULL DEFAULT 0;

-- Marca las quotes que ya entraron por el API (pasadas a producción en el mismo momento en que se crearon, sin firma).
UPDATE quotes SET via_api = 1
 WHERE prod_requested_at IS NOT NULL AND sign_status <> 'signed'
   AND ABS(TIMESTAMPDIFF(SECOND, created_at, prod_requested_at)) <= 5;

-- Si usas el SQL en vez de php spark migrate, registra la migración para que spark no la vuelva a correr:
INSERT INTO migrations (version, class, `group`, namespace, time, batch)
SELECT '2026-11-24-120000', 'App\\Database\\Migrations\\CreateQuoteFiles', 'default', 'App', UNIX_TIMESTAMP(), COALESCE(MAX(batch), 0) + 1 FROM migrations
 WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE version = '2026-11-24-120000');
