-- ============================================================
--  GraphMind – MySQL Schema
--  Run this once in phpMyAdmin or MySQL CLI before starting
-- ============================================================

CREATE DATABASE IF NOT EXISTS graphmind
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE graphmind;

-- ── Topics (nodes of the knowledge graph) ──────────────────
CREATE TABLE IF NOT EXISTS topics (
    id         INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    name       VARCHAR(255)    NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_topic_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Topic relations (directed edges) ───────────────────────
CREATE TABLE IF NOT EXISTS topic_relations (
    id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    from_id INT UNSIGNED NOT NULL,
    to_id   INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE  KEY uq_relation (from_id, to_id),
    CONSTRAINT fk_relation_from FOREIGN KEY (from_id)
        REFERENCES topics (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_relation_to   FOREIGN KEY (to_id)
        REFERENCES topics (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
